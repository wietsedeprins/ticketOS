<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Notifications\ResetPasswordNotification;
use App\Domain\Identity\Notifications\VerifyEmailNotification;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class AuthenticationTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    /** A first-party SPA origin from config/sanctum.php (stateful). */
    private const SPA = ['Origin' => 'http://localhost:5174', 'Referer' => 'http://localhost:5174/'];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seedAccessCatalog();
    }

    public function test_registration_normalizes_email_sends_verification_and_logs_in(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Synthetic Person',
            'email' => '  New.User@Example.TEST ',
            'password' => 'A-long-password-123',
            'password_confirmation' => 'A-long-password-123',
            'locale' => 'fr',
        ], self::SPA);

        $response->assertCreated()
            ->assertJsonPath('data.attributes.email', 'new.user@example.test')
            ->assertJsonPath('data.attributes.email_verified', false)
            ->assertJsonPath('data.attributes.locale', 'fr')
            ->assertJsonMissingPath('data.attributes.password');

        $user = User::query()->where('email', 'new.user@example.test')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.registered', 'target_id' => $user->public_id]);
    }

    public function test_registration_rejects_duplicate_normalized_email_and_weak_password(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'X', 'email' => 'TAKEN@example.test', 'password' => 'A-long-password-123', 'password_confirmation' => 'A-long-password-123',
        ])->assertUnprocessable()->assertJsonPath('error.code', 'email_taken');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'X', 'email' => 'weak@example.test', 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['password']]]]);
    }

    public function test_email_verification_link_is_signed_and_uses_public_id(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('api.v1.auth.email.verify', now()->addHour(), ['user' => $user->public_id, 'hash' => sha1($user->email)]);

        $this->assertStringNotContainsString($user->email, $url);

        // Tampered signature: rejected.
        $this->get($url.'x')->assertForbidden();
        $this->assertFalse($user->refresh()->hasVerifiedEmail());

        $this->get($url)->assertRedirect(config('ticketos.frontend.organizer_url').'/email-verified?status=verified');
        $this->assertTrue($user->refresh()->hasVerifiedEmail());

        // Wrong hash with a valid signature for another address: not verified.
        $other = User::factory()->unverified()->create();
        $bad = URL::temporarySignedRoute('api.v1.auth.email.verify', now()->addHour(), ['user' => $other->public_id, 'hash' => sha1('someone@example.test')]);
        $this->get($bad)->assertRedirect(config('ticketos.frontend.organizer_url').'/email-verified?status=invalid');
        $this->assertFalse($other->refresh()->hasVerifiedEmail());
    }

    public function test_session_login_and_logout_for_spa(): void
    {
        $user = User::factory()->create(['email' => 'login@example.test']);

        $this->postJson('/api/v1/auth/login', ['email' => 'LOGIN@example.test', 'password' => UserFactory::PASSWORD], self::SPA)
            ->assertOk()->assertJsonPath('data.id', $user->public_id);
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotNull($user->refresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login.succeeded', 'actor_user_id' => $user->id]);

        $this->getJson('/api/v1/me', self::SPA)->assertOk();

        $this->postJson('/api/v1/auth/logout', [], self::SPA)->assertOk();
        $this->assertGuest('web');
    }

    public function test_session_login_is_refused_for_non_spa_clients(): void
    {
        User::factory()->create(['email' => 'nospa@example.test']);

        $this->postJson('/api/v1/auth/login', ['email' => 'nospa@example.test', 'password' => UserFactory::PASSWORD])
            ->assertStatus(400)->assertJsonPath('error.code', 'session_unavailable');
    }

    public function test_wrong_password_and_unknown_email_give_the_same_answer(): void
    {
        User::factory()->create(['email' => 'known@example.test']);

        $wrong = $this->postJson('/api/v1/auth/login', ['email' => 'known@example.test', 'password' => 'Wrong-password-1'], self::SPA);
        $unknown = $this->postJson('/api/v1/auth/login', ['email' => 'unknown@example.test', 'password' => 'Wrong-password-1'], self::SPA);

        $wrong->assertUnauthorized()->assertJsonPath('error.code', 'invalid_credentials');
        $unknown->assertUnauthorized()->assertJsonPath('error.code', 'invalid_credentials');
        $this->assertSame($wrong->json('error.message'), $unknown->json('error.message'));
        $this->assertGuest('web');
        $this->assertSame(2, AuditLog::query()->where('action', 'auth.login.failed')->count());
    }

    public function test_login_is_rate_limited_per_email_and_ip(): void
    {
        User::factory()->create(['email' => 'brute@example.test']);
        config(['ticketos.rate_limits.login_per_minute' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'brute@example.test', 'password' => 'Wrong-password-1'], self::SPA)->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'brute@example.test', 'password' => UserFactory::PASSWORD], self::SPA)
            ->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');
    }

    public function test_mfa_user_needs_a_valid_code_to_log_in(): void
    {
        User::factory()->withMfa(self::MFA_SECRET)->create(['email' => 'mfa@example.test']);
        $credentials = ['email' => 'mfa@example.test', 'password' => UserFactory::PASSWORD];

        $this->postJson('/api/v1/auth/login', $credentials, self::SPA)
            ->assertUnauthorized()->assertJsonPath('error.code', 'mfa_required');
        $this->assertGuest('web');

        $this->postJson('/api/v1/auth/login', $credentials + ['mfa_code' => '000000'], self::SPA)
            ->assertUnauthorized()->assertJsonPath('error.code', 'invalid_mfa_code');
        $this->assertGuest('web');

        $this->postJson('/api/v1/auth/login', $credentials + ['mfa_code' => $this->currentTotp()], self::SPA)->assertOk();
        $this->assertAuthenticated('web');
    }

    public function test_blocked_user_cannot_log_in_and_loses_existing_access(): void
    {
        $user = User::factory()->create(['email' => 'blocked@example.test']);

        $this->actingAsUser($user)->getJson('/api/v1/me')->assertOk();

        $user->forceFill(['status' => 'blocked'])->save();
        $this->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('error.code', 'account_blocked');

        $this->postJson('/api/v1/auth/tokens', ['email' => 'blocked@example.test', 'password' => UserFactory::PASSWORD, 'device_name' => 'phone'])
            ->assertForbidden()->assertJsonPath('error.code', 'account_blocked');
    }

    public function test_password_reset_flow_does_not_leak_accounts_and_revokes_tokens(): void
    {
        $user = User::factory()->create(['email' => 'reset@example.test']);
        $this->postJson('/api/v1/auth/tokens', ['email' => 'reset@example.test', 'password' => UserFactory::PASSWORD, 'device_name' => 'phone'])->assertCreated();
        $this->assertSame(1, $user->tokens()->count());

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test'])->assertStatus(202);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'Reset@example.test'])->assertStatus(202);

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $n) use (&$token, $user): bool {
            $url = $n->toMail($user)->actionUrl;
            $this->assertStringNotContainsString('reset@example.test', $url, 'No e-mail address in the reset URL.');
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $token = $query['token'];

            return true;
        });

        $this->postJson('/api/v1/auth/reset-password', ['email' => 'reset@example.test', 'token' => 'invalid', 'password' => 'New-password-12345', 'password_confirmation' => 'New-password-12345'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'invalid_reset_token');

        $this->postJson('/api/v1/auth/reset-password', ['email' => 'reset@example.test', 'token' => $token, 'password' => 'New-password-12345', 'password_confirmation' => 'New-password-12345'])
            ->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_reset', 'target_id' => $user->public_id]);
        $this->postJson('/api/v1/auth/tokens', ['email' => 'reset@example.test', 'password' => 'New-password-12345', 'device_name' => 'phone'])->assertCreated();
    }

    public function test_password_change_requires_current_password(): void
    {
        $user = User::factory()->create();
        $this->actingAsUser($user);

        $this->putJson('/api/v1/me/password', ['current_password' => 'wrong', 'password' => 'New-password-12345', 'password_confirmation' => 'New-password-12345'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'invalid_current_password');

        $this->putJson('/api/v1/me/password', ['current_password' => UserFactory::PASSWORD, 'password' => 'New-password-12345', 'password_confirmation' => 'New-password-12345'])
            ->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password_changed', 'target_id' => $user->public_id]);
    }

    public function test_mobile_tokens_are_short_lived_and_refresh_tokens_rotate(): void
    {
        $user = User::factory()->create(['email' => 'mobile@example.test']);

        $issued = $this->postJson('/api/v1/auth/tokens', ['email' => 'mobile@example.test', 'password' => UserFactory::PASSWORD, 'device_name' => 'Pixel'])
            ->assertCreated()->json('data');

        $this->assertStringStartsWith('tkos_rt_', $issued['refresh_token']);
        $this->assertEqualsWithDelta(now()->addMinutes(15)->timestamp, strtotime($issued['access_token_expires_at']), 5);
        $this->assertDatabaseMissing('refresh_tokens', ['token_hash' => $issued['refresh_token']]);
        $this->assertDatabaseHas('refresh_tokens', ['token_hash' => hash('sha256', $issued['refresh_token'])]);

        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$issued['access_token']])->assertOk();

        $rotated = $this->postJson('/api/v1/auth/tokens/refresh', ['refresh_token' => $issued['refresh_token']])->assertOk()->json('data');
        $this->assertNotSame($issued['refresh_token'], $rotated['refresh_token']);

        // The old access token was replaced.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$issued['access_token']])->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$rotated['access_token']])->assertOk();
    }

    public function test_refresh_token_reuse_revokes_the_whole_family(): void
    {
        User::factory()->create(['email' => 'reuse@example.test']);
        $first = $this->postJson('/api/v1/auth/tokens', ['email' => 'reuse@example.test', 'password' => UserFactory::PASSWORD, 'device_name' => 'Pixel'])->json('data');
        $second = $this->postJson('/api/v1/auth/tokens/refresh', ['refresh_token' => $first['refresh_token']])->assertOk()->json('data');

        // Replaying the already-used token (e.g. stolen) ...
        $this->postJson('/api/v1/auth/tokens/refresh', ['refresh_token' => $first['refresh_token']])
            ->assertUnauthorized()->assertJsonPath('error.code', 'invalid_refresh_token');

        // ... also kills the legitimate successor.
        $this->postJson('/api/v1/auth/tokens/refresh', ['refresh_token' => $second['refresh_token']])->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$second['access_token']])->assertUnauthorized();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.token.refresh_reuse_detected']);
    }

    public function test_expired_access_token_is_rejected(): void
    {
        User::factory()->create(['email' => 'expire@example.test']);
        $tokens = $this->postJson('/api/v1/auth/tokens', ['email' => 'expire@example.test', 'password' => UserFactory::PASSWORD, 'device_name' => 'Pixel'])->json('data');

        $this->travel(16)->minutes();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$tokens['access_token']])->assertUnauthorized();
    }

    public function test_user_can_list_and_revoke_only_own_tokens(): void
    {
        $user = User::factory()->create(['email' => 'own@example.test']);
        $other = User::factory()->create(['email' => 'other@example.test']);
        $mine = $this->postJson('/api/v1/auth/tokens', ['email' => 'own@example.test', 'password' => UserFactory::PASSWORD, 'device_name' => 'A'])->json('data');
        $this->postJson('/api/v1/auth/tokens', ['email' => 'other@example.test', 'password' => UserFactory::PASSWORD, 'device_name' => 'B'])->assertCreated();
        $otherTokenId = (string) $other->tokens()->value('id');

        $auth = ['Authorization' => 'Bearer '.$mine['access_token']];
        $list = $this->getJson('/api/v1/me/tokens', $auth)->assertOk()->json('data');
        $this->assertCount(1, $list);
        $this->assertTrue($list[0]['attributes']['current']);
        $this->assertArrayNotHasKey('token', $list[0]['attributes']);

        $this->deleteJson('/api/v1/me/tokens/'.$otherTokenId, [], $auth)->assertNotFound();
        $this->assertSame(1, $other->tokens()->count());

        $this->deleteJson('/api/v1/me/tokens/'.$list[0]['id'], [], $auth)->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(1, DB::table('refresh_tokens')->where('user_id', $user->id)->whereNotNull('revoked_at')->count());
    }

    public function test_unauthenticated_requests_get_401(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->getJson('/api/v1/organizations')->assertUnauthorized();
    }
}
