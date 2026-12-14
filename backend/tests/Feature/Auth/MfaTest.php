<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class MfaTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    public function test_enrolment_stores_encrypted_secret_and_returns_recovery_codes_once(): void
    {
        $user = User::factory()->create();
        $this->actingAsUser($user);

        $setup = $this->postJson('/api/v1/me/mfa/setup')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data');
        $this->assertStringStartsWith('otpauth://totp/', $setup['otpauth_url']);
        $this->assertStringContainsString('<svg', $setup['qr_svg']);

        // Encrypted at rest: the raw column does not contain the secret.
        $raw = (string) DB::table('users')->where('id', $user->id)->value('mfa_secret');
        $this->assertStringNotContainsString($setup['secret'], $raw);
        $this->assertFalse($user->refresh()->mfa_enabled);

        $this->postJson('/api/v1/me/mfa/confirm', ['code' => '123456'])->assertUnprocessable()->assertJsonPath('error.code', 'invalid_mfa_code');

        $code = app(Google2FA::class)->getCurrentOtp($setup['secret']);
        $codes = $this->postJson('/api/v1/me/mfa/confirm', ['code' => $code])->assertOk()->json('data.recovery_codes');

        $this->assertCount(8, $codes);
        $this->assertTrue($user->refresh()->mfa_enabled);
        $stored = (string) DB::table('users')->where('id', $user->id)->value('mfa_recovery_codes');
        foreach ($codes as $plain) {
            $this->assertStringNotContainsString($plain, $stored);
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'mfa.enabled', 'target_id' => $user->public_id]);
    }

    public function test_a_totp_code_cannot_be_replayed(): void
    {
        $user = User::factory()->withMfa(self::MFA_SECRET)->create(['email' => 'replay@example.test']);
        $code = $this->currentTotp();
        $payload = ['email' => 'replay@example.test', 'password' => UserFactory::PASSWORD, 'device_name' => 'x', 'mfa_code' => $code];

        $this->postJson('/api/v1/auth/tokens', $payload)->assertCreated();
        $this->postJson('/api/v1/auth/tokens', $payload)->assertUnauthorized()->assertJsonPath('error.code', 'invalid_mfa_code');
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_recovery_codes_work_exactly_once(): void
    {
        $user = User::factory()->create(['email' => 'recover@example.test']);
        $this->actingAsUser($user);
        $secret = $this->postJson('/api/v1/me/mfa/setup')->json('data.secret');
        $codes = $this->postJson('/api/v1/me/mfa/confirm', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->json('data.recovery_codes');

        $payload = ['email' => 'recover@example.test', 'password' => UserFactory::PASSWORD, 'device_name' => 'x', 'mfa_code' => strtolower($codes[0])];
        $this->postJson('/api/v1/auth/tokens', $payload)->assertCreated();
        $this->postJson('/api/v1/auth/tokens', $payload)->assertUnauthorized();
        $this->assertDatabaseHas('audit_logs', ['action' => 'mfa.recovery_code_used']);
    }

    public function test_disabling_requires_a_valid_code(): void
    {
        $user = User::factory()->withMfa(self::MFA_SECRET)->create();
        $this->actingAsUser($user);

        $this->postJson('/api/v1/me/mfa/disable', ['code' => '000000'])->assertUnprocessable();
        $this->assertTrue($user->refresh()->mfa_enabled);

        $this->postJson('/api/v1/me/mfa/disable', ['code' => $this->currentTotp()])->assertOk();
        $this->assertFalse($user->refresh()->mfa_enabled);
        $this->assertNull($user->mfa_secret);
        $this->assertDatabaseHas('audit_logs', ['action' => 'mfa.disabled']);
    }
}
