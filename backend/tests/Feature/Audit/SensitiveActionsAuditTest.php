<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Authorization\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;
use Throwable;

/**
 * Sprint 1: every sensitive identity/organization action leaves an audit
 * record, audit records never contain secrets, and they cannot be changed.
 */
final class SensitiveActionsAuditTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const SPA = ['Origin' => 'http://localhost:5174', 'Referer' => 'http://localhost:5174/'];

    public function test_sensitive_actions_are_audited_without_secrets(): void
    {
        Notification::fake();
        Storage::fake('local');
        $this->seedAccessCatalog();
        $password = 'Very-secret-passphrase-42';

        // Identity: register, failed + successful token login, token revoke.
        $this->postJson('/api/v1/auth/register', ['name' => 'Audit Person', 'email' => 'audit@example.test', 'password' => $password, 'password_confirmation' => $password], self::SPA)->assertCreated();
        $user = User::query()->where('email', 'audit@example.test')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/auth/tokens', ['email' => 'audit@example.test', 'password' => 'Wrong-passphrase-0000', 'device_name' => 'phone'])->assertUnauthorized();
        $tokens = $this->postJson('/api/v1/auth/tokens', ['email' => 'audit@example.test', 'password' => $password, 'device_name' => 'phone'])->assertCreated()->json('data');

        // Organization lifecycle as the new owner.
        $this->actingAsUser($user);
        $org = $this->postJson('/api/v1/organizations', [
            'name' => 'Audit Events', 'slug' => 'audit-events', 'legal_name' => 'Audit Events BV', 'country_code' => 'BE',
            'default_locale' => 'nl', 'timezone' => 'Europe/Brussels',
        ])->assertCreated()->json('data');
        $orgUrl = '/api/v1/organizations/'.$org['id'];
        $this->patchJson($orgUrl, ['name' => 'Audit Events 2'])->assertOk();
        $role = $this->postJson($orgUrl.'/roles', ['name' => 'Door', 'permissions' => ['events.view']])->assertCreated()->json('data.id');
        $scanner = (string) Role::query()->whereNull('organization_id')->where('key', 'scanner')->value('public_id');
        $this->postJson($orgUrl.'/invitations', ['email' => 'Invitee@Example.test', 'kind' => 'staff', 'role_ids' => [$scanner]])->assertCreated();
        $key = $this->postJson($orgUrl.'/api-credentials', ['name' => 'Box office', 'scopes' => ['organization:read']])->assertCreated()->json('data.attributes.key');
        $this->postJson($orgUrl.'/exports/members')->assertAccepted();
        $this->putJson($orgUrl.'/security', ['require_mfa' => false])->assertOk();

        // Platform action with reason.
        $admin = $this->platformUser('platform_superadmin');
        $this->actingAsUser($admin);
        $this->putJson('/api/v1/platform/organizations/'.$org['id'].'/status', ['status' => 'active', 'reason' => 'KYC documents verified'])->assertOk();

        $actions = DB::table('audit_logs')->pluck('action')->all();
        foreach ([
            'auth.registered', 'auth.login.failed', 'auth.token.issued', 'organization.created', 'organization.updated',
            'role.created', 'invitation.created', 'api_credential.created', 'export.requested',
            'organization.security_updated', 'organization.status_changed',
        ] as $expected) {
            $this->assertContains($expected, $actions, "Missing audit record for {$expected}.");
        }

        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.status_changed', 'reason' => 'KYC documents verified', 'actor_user_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.created', 'target_id' => $role]);

        // No secret or credential material anywhere in the audit trail.
        $dump = DB::table('audit_logs')->get()->toJson();
        [, , , $keySecret] = explode('_', (string) $key);
        foreach ([$password, 'Wrong-passphrase-0000', $tokens['access_token'], $tokens['refresh_token'], $keySecret, 'invitee@example.test'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }

        // Failed logins do not store the attempted address in plaintext.
        $failed = DB::table('audit_logs')->where('action', 'auth.login.failed')->first();
        $this->assertStringNotContainsString('audit@example.test', (string) $failed->after_json.(string) $failed->before_json);
    }

    public function test_audit_records_are_append_only_through_the_model(): void
    {
        $this->seedAccessCatalog();
        [$org] = $this->createOrganization();
        $log = AuditLog::query()->where('organization_id', $org->id)->firstOrFail();

        foreach ([fn () => $log->forceFill(['action' => 'tampered'])->save(), fn () => $log->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('Audit log mutation should have been refused.');
            } catch (Throwable $e) {
                $this->assertStringContainsString('AuditLog', $e->getMessage());
            }
        }

        $this->assertDatabaseMissing('audit_logs', ['action' => 'tampered']);
    }

    public function test_platform_audit_log_requires_permission_and_filters_by_organization(): void
    {
        $this->seedAccessCatalog();
        [$orgA] = $this->createOrganization('Org A');
        [$orgB] = $this->createOrganization('Org B');

        $this->actingAsUser($this->platformUser('technical_operator'));
        $this->getJson('/api/v1/platform/audit-logs')->assertForbidden();

        $this->actingAsUser($this->platformUser('support_agent'));
        $entries = $this->getJson('/api/v1/platform/audit-logs?filter[organization_id]='.$orgA->public_id)->assertOk()->json('data');
        $this->assertNotEmpty($entries);
        $targets = array_column(array_column($entries, 'attributes'), 'target_id');
        $this->assertNotContains($orgB->public_id, $targets);

        // Resources never expose IP address or user agent.
        $this->assertArrayNotHasKey('ip_address', $entries[0]['attributes']);
        $this->assertArrayNotHasKey('user_agent', $entries[0]['attributes']);
    }
}
