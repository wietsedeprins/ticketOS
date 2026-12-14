<?php

declare(strict_types=1);

namespace Tests\Feature\ApiCredentials;

use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Domain\Organizations\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

final class ApiCredentialTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private Organization $org;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAccessCatalog();
        [$this->org, $this->owner] = $this->createOrganization();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{0: string, 1: string} [public id, plaintext key]
     */
    private function createKey(array $scopes = ['organization:read'], array $extra = []): array
    {
        $this->actingAsUser($this->owner);
        $response = $this->postJson($this->orgUrl($this->org, 'api-credentials'), ['name' => 'Box office', 'scopes' => $scopes] + $extra)
            ->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private');

        return [$response->json('data.id'), $response->json('data.attributes.key')];
    }

    public function test_key_is_shown_once_and_only_its_hash_is_stored(): void
    {
        [$id, $key] = $this->createKey(['organization:read', 'events:read']);

        $environment = preg_quote((string) config('ticketos.api_credentials.key_environment'), '/');
        $this->assertMatchesRegularExpression('/^tkos_'.$environment.'_[A-Za-z0-9]{12}_[A-Za-z0-9]{48}$/', $key);
        $credential = ApiCredential::query()->where('public_id', $id)->firstOrFail();
        [, , $prefix, $secret] = explode('_', $key);
        $this->assertSame($prefix, $credential->key_prefix);
        $this->assertSame(hash('sha256', $secret), $credential->secret_hash);
        $this->assertSame(0, DB::table('api_credentials')->where('secret_hash', $secret)->count());

        $listing = $this->getJson($this->orgUrl($this->org, 'api-credentials'))->assertOk();
        $this->assertStringNotContainsString($secret, $listing->getContent());
        $this->assertArrayNotHasKey('key', $listing->json('data.0.attributes'));
        $this->assertArrayNotHasKey('secret_hash', $listing->json('data.0.attributes'));

        // Audit records the creation without the secret.
        $audit = DB::table('audit_logs')->where('action', 'api_credential.created')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($secret, (string) $audit->after_json);
    }

    public function test_key_authenticates_for_its_own_organization_only(): void
    {
        [, $key] = $this->createKey();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $key])->assertOk()
            ->assertJsonPath('data.organization.id', $this->org->public_id)
            ->assertJsonPath('data.credential.scopes', ['organization:read']);
        $this->getJson($this->orgUrl($this->org), ['X-API-Key' => $key])->assertOk()->assertJsonPath('data.id', $this->org->public_id);

        [$other] = $this->createOrganization('Other Org');
        $this->getJson($this->orgUrl($other), ['X-API-Key' => $key])->assertNotFound();

        // Without a key the integration endpoint refuses.
        $this->getJson('/api/v1/integration/whoami')->assertUnauthorized();
    }

    public function test_scopes_are_enforced_and_unscoped_routes_deny_keys(): void
    {
        [$key] = $this->apiKey($this->org, ['events:read']);

        $this->getJson($this->orgUrl($this->org), ['X-API-Key' => $key])
            ->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope')->assertJsonPath('error.details.required_scope', 'organization:read');

        foreach (['members', 'roles', 'invitations', 'api-credentials', 'audit-logs'] as $path) {
            $this->getJson($this->orgUrl($this->org, $path), ['X-API-Key' => $key])->assertForbidden();
        }

        // A key never reaches user-only endpoints.
        $this->getJson('/api/v1/me', ['X-API-Key' => $key])->assertUnauthorized();
    }

    public function test_unknown_scopes_are_rejected(): void
    {
        $this->actingAsUser($this->owner);
        $this->postJson($this->orgUrl($this->org, 'api-credentials'), ['name' => 'Bad', 'scopes' => ['admin:*']])
            ->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
        $this->postJson($this->orgUrl($this->org, 'api-credentials'), ['name' => 'Bad', 'scopes' => ['organization:read'], 'expires_at' => now()->subDay()->toIso8601String()])
            ->assertUnprocessable();
    }

    public function test_revoked_expired_tampered_and_malformed_keys_are_rejected(): void
    {
        [$id, $key] = $this->createKey();
        $this->postJson($this->orgUrl($this->org, "api-credentials/{$id}/revoke"))->assertOk()->assertJsonPath('data.attributes.status', 'revoked');
        $this->assertDatabaseHas('audit_logs', ['action' => 'api_credential.revoked', 'target_id' => $id]);
        $this->postJson($this->orgUrl($this->org, "api-credentials/{$id}/rotate"))->assertConflict()->assertJsonPath('error.code', 'credential_not_active');

        [$expiredKey, $expired] = $this->apiKey($this->org, ['organization:read'], now()->addMinute());
        $this->travel(2)->minutes();

        [$validKey] = $this->apiKey($this->org, ['organization:read']);
        $tampered = substr($validKey, 0, -1).(str_ends_with($validKey, 'a') ? 'b' : 'a');
        $this->app['auth']->forgetGuards();

        foreach ([$key, $expiredKey, $tampered, 'tkos_live_short', 'Bearer nonsense'] as $bad) {
            $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $bad])->assertUnauthorized()->assertJsonPath('error.code', 'invalid_api_key');
        }
        $this->assertSame('expired', $expired->refresh()->status());

        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $validKey])->assertOk();
    }

    public function test_rotation_without_grace_revokes_the_old_key_immediately(): void
    {
        [$id, $oldKey] = $this->createKey(['organization:read'], ['rate_limit_per_minute' => 50]);

        $response = $this->postJson($this->orgUrl($this->org, "api-credentials/{$id}/rotate"))->assertCreated();
        $newKey = $response->json('data.attributes.key');
        $this->assertNotSame($oldKey, $newKey);
        $response->assertJsonPath('data.attributes.scopes', ['organization:read'])->assertJsonPath('data.attributes.rate_limit_per_minute', 50);
        $this->assertDatabaseHas('audit_logs', ['action' => 'api_credential.rotated', 'target_id' => $response->json('data.id')]);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $oldKey])->assertUnauthorized();
        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $newKey])->assertOk();
    }

    public function test_rotation_with_grace_keeps_the_old_key_until_the_grace_ends(): void
    {
        [$id, $oldKey] = $this->createKey();
        $newKey = $this->postJson($this->orgUrl($this->org, "api-credentials/{$id}/rotate"), ['grace_period_minutes' => 10])->assertCreated()->json('data.attributes.key');
        $this->postJson($this->orgUrl($this->org, "api-credentials/{$id}/rotate"), ['grace_period_minutes' => 99999])->assertUnprocessable();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $oldKey])->assertOk();
        $this->travel(11)->minutes();
        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $oldKey])->assertUnauthorized();
        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $newKey])->assertOk();
    }

    public function test_keys_stop_working_when_the_organization_is_suspended(): void
    {
        [$key] = $this->apiKey($this->org, ['organization:read']);
        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $key])->assertOk();

        $this->org->forceFill(['status' => 'suspended'])->save();
        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $key])->assertUnauthorized();
    }

    public function test_each_credential_has_its_own_rate_limit(): void
    {
        [$limited] = $this->apiKey($this->org, ['organization:read']);
        ApiCredential::query()->withoutGlobalScopes()->latest('id')->firstOrFail()->forceFill(['rate_limit_per_minute' => 2])->save();
        [$other] = $this->apiKey($this->org, ['organization:read']);

        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $limited])->assertOk();
        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $limited])->assertOk();
        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $limited])->assertStatus(429);

        // Another credential is unaffected.
        $this->getJson('/api/v1/integration/whoami', ['X-API-Key' => $other])->assertOk();
    }

    public function test_only_permitted_members_manage_credentials(): void
    {
        [$id] = $this->createKey();
        [$finance] = $this->addMember($this->org, ['finance_manager']);
        $this->actingAsUser($finance);

        $this->getJson($this->orgUrl($this->org, 'api-credentials'))->assertForbidden();
        $this->postJson($this->orgUrl($this->org, "api-credentials/{$id}/revoke"))->assertForbidden();
        $this->postJson($this->orgUrl($this->org, "api-credentials/{$id}/rotate"))->assertForbidden();
        $this->assertNull(ApiCredential::query()->where('public_id', $id)->value('revoked_at'));
    }
}
