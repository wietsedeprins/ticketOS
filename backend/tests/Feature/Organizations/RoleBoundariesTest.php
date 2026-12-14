<?php

declare(strict_types=1);

namespace Tests\Feature\Organizations;

use App\Domain\ApiCredentials\ApiScope;
use App\Domain\Authorization\Models\AccessPermission;
use App\Domain\Authorization\Models\Role;
use App\Domain\Organizations\Enums\MembershipKind;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/**
 * Role/permission matrix (docs/security/ROLE_PERMISSION_MATRIX.md) enforced
 * end-to-end, plus least-privilege rules for role assignment.
 */
final class RoleBoundariesTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->seedAccessCatalog();
        [$this->org] = $this->createOrganization();
    }

    /**
     * Expected outcome per role (true = allowed) for representative endpoints.
     *
     * @return array<string, array{0: string, 1: array<string, bool>}>
     */
    public static function matrix(): array
    {
        $none = [
            'view_org' => true, 'update_org' => false, 'view_members' => false, 'invite' => false,
            'view_roles' => false, 'manage_roles' => false, 'view_keys' => false, 'manage_keys' => false,
            'audit' => false, 'export' => false, 'security' => false,
        ];

        return [
            'organization_owner' => ['organization_owner', array_map(static fn () => true, $none)],
            'organization_admin' => ['organization_admin', array_map(static fn () => true, $none)],
            'event_manager' => ['event_manager', ['view_roles' => true] + $none],
            'finance_manager' => ['finance_manager', ['export' => true] + $none],
            'marketing_manager' => ['marketing_manager', $none],
            'ticket_seller' => ['ticket_seller', $none],
            'access_supervisor' => ['access_supervisor', $none],
            'scanner' => ['scanner', $none],
            'external_partner' => ['external_partner', $none],
        ];
    }

    /**
     * @param  array<string, bool>  $expected
     */
    #[DataProvider('matrix')]
    public function test_role_matrix_is_enforced(string $roleKey, array $expected): void
    {
        [$user] = $this->addMember($this->org, [$roleKey]);
        $this->actingAsUser($user);
        $scanner = Role::query()->assignableIn($this->org)->where('key', 'scanner')->firstOrFail()->public_id;

        $calls = [
            'view_org' => fn () => $this->getJson($this->orgUrl($this->org)),
            'update_org' => fn () => $this->patchJson($this->orgUrl($this->org), ['name' => 'Changed']),
            'view_members' => fn () => $this->getJson($this->orgUrl($this->org, 'members')),
            'invite' => fn () => $this->postJson($this->orgUrl($this->org, 'invitations'), ['email' => 'n'.uniqid().'@example.test', 'kind' => 'staff', 'role_ids' => [$scanner]]),
            'view_roles' => fn () => $this->getJson($this->orgUrl($this->org, 'roles')),
            'manage_roles' => fn () => $this->postJson($this->orgUrl($this->org, 'roles'), ['name' => 'Viewer '.uniqid(), 'permissions' => ['events.view']]),
            'view_keys' => fn () => $this->getJson($this->orgUrl($this->org, 'api-credentials')),
            'manage_keys' => fn () => $this->postJson($this->orgUrl($this->org, 'api-credentials'), ['name' => 'Matrix key', 'scopes' => ['organization:read']]),
            'audit' => fn () => $this->getJson($this->orgUrl($this->org, 'audit-logs')),
            'export' => fn () => $this->postJson($this->orgUrl($this->org, 'exports/members')),
            'security' => fn () => $this->putJson($this->orgUrl($this->org, 'security'), ['require_mfa' => false]),
        ];

        foreach ($calls as $name => $call) {
            $status = $call()->getStatusCode();

            if ($expected[$name]) {
                $this->assertContains($status, [200, 201, 202], "{$roleKey} should be allowed to {$name}, got {$status}.");
            } else {
                $this->assertSame(403, $status, "{$roleKey} should be denied {$name}, got {$status}.");
            }
        }
    }

    public function test_admin_cannot_grant_owner_role_or_strip_an_owner(): void
    {
        [$admin] = $this->addMember($this->org, ['organization_admin']);
        [, $target] = $this->addMember($this->org, ['scanner']);
        $owner = $this->org->memberships()->orderBy('id')->firstOrFail();
        $ownerRole = Role::query()->assignableIn($this->org)->where('key', 'organization_owner')->firstOrFail()->public_id;
        $scannerRole = Role::query()->assignableIn($this->org)->where('key', 'scanner')->firstOrFail()->public_id;
        $this->actingAsUser($admin);

        $this->putJson($this->orgUrl($this->org, "members/{$target->public_id}/roles"), ['role_ids' => [$ownerRole]])
            ->assertForbidden()->assertJsonPath('error.code', 'privilege_escalation');

        $this->putJson($this->orgUrl($this->org, "members/{$owner->public_id}/roles"), ['role_ids' => [$scannerRole]])
            ->assertForbidden()->assertJsonPath('error.code', 'privilege_escalation');

        $this->patchJson($this->orgUrl($this->org, "members/{$owner->public_id}"), ['status' => 'suspended'])
            ->assertForbidden()->assertJsonPath('error.code', 'privilege_escalation');

        // Allowed: a role within the admin's own permissions.
        $this->putJson($this->orgUrl($this->org, "members/{$target->public_id}/roles"), ['role_ids' => [$scannerRole, Role::query()->assignableIn($this->org)->where('key', 'event_manager')->value('public_id')]])
            ->assertOk()->assertJsonCount(2, 'data.attributes.roles');
        $this->assertDatabaseHas('audit_logs', ['action' => 'membership.roles_changed', 'target_id' => $target->public_id]);
    }

    public function test_partner_and_external_seller_cannot_get_staff_only_roles(): void
    {
        [, $partner] = $this->addMember($this->org, ['external_partner'], MembershipKind::Partner);
        [, $seller] = $this->addMember($this->org, ['ticket_seller'], MembershipKind::ExternalSeller);
        $owner = $this->org->memberships()->orderBy('id')->firstOrFail()->user()->firstOrFail();
        $admin = Role::query()->assignableIn($this->org)->where('key', 'organization_admin')->value('public_id');
        $this->actingAsUser($owner);

        foreach ([$partner, $seller] as $membership) {
            $this->putJson($this->orgUrl($this->org, "members/{$membership->public_id}/roles"), ['role_ids' => [$admin]])
                ->assertUnprocessable()->assertJsonPath('error.code', 'role_not_allowed_for_kind');
        }

        $this->postJson($this->orgUrl($this->org, 'invitations'), ['email' => 'partner@example.test', 'kind' => 'partner', 'role_ids' => [$admin]])
            ->assertUnprocessable()->assertJsonPath('error.code', 'role_not_allowed_for_kind');
    }

    public function test_staff_only_permissions_never_reach_non_staff_even_via_custom_role(): void
    {
        // A custom role mixing allowed and staff-only permissions, assigned
        // directly in the database (bypassing the API guard).
        [$user, $membership] = $this->addMember($this->org, ['scanner'], MembershipKind::Partner);
        $role = new Role;
        $role->forceFill(['organization_id' => $this->org->id, 'key' => 'mixed', 'name' => 'Mixed', 'scope_type' => 'organization'])->save();
        $role->permissions()->sync(AccessPermission::query()->whereIn('key', ['events.view', 'members.view'])->pluck('id'));
        $membership->roles()->attach($role->id);

        $this->actingAsUser($user);
        $this->getJson($this->orgUrl($this->org, 'members'))->assertForbidden();
        $permissions = $this->getJson('/api/v1/me')->json('data.memberships.0.permissions');
        $this->assertContains('events.view', $permissions);
        $this->assertNotContains('members.view', $permissions);
    }

    public function test_custom_roles_are_limited_to_own_permissions(): void
    {
        [$manager] = $this->addMember($this->org, ['organization_admin']);
        $this->actingAsUser($manager);

        // organization.close is owner-only: an admin cannot create a role with it.
        $this->postJson($this->orgUrl($this->org, 'roles'), ['name' => 'Closer', 'permissions' => ['organization.close']])
            ->assertForbidden()->assertJsonPath('error.code', 'privilege_escalation');
        $this->postJson($this->orgUrl($this->org, 'roles'), ['name' => 'Bogus', 'permissions' => ['platform.users.manage']])
            ->assertUnprocessable()->assertJsonPath('error.code', 'unknown_permission');

        $role = $this->postJson($this->orgUrl($this->org, 'roles'), ['name' => 'Door team', 'permissions' => ['events.view', 'access.scan']])
            ->assertCreated()->assertJsonPath('data.attributes.is_custom', true)->json('data');
        $this->patchJson($this->orgUrl($this->org, 'roles/'.$role['id']), ['permissions' => ['events.view']])->assertOk()
            ->assertJsonPath('data.attributes.permissions', ['events.view']);

        // Built-in templates are read-only.
        $template = Role::query()->assignableIn($this->org)->where('key', 'scanner')->value('public_id');
        $this->patchJson($this->orgUrl($this->org, 'roles/'.$template), ['name' => 'Hacked'])->assertForbidden();
        $this->deleteJson($this->orgUrl($this->org, 'roles/'.$template))->assertForbidden();

        $this->deleteJson($this->orgUrl($this->org, 'roles/'.$role['id']))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.deleted', 'target_id' => $role['id']]);
    }

    public function test_role_in_use_cannot_be_deleted(): void
    {
        $owner = $this->org->memberships()->orderBy('id')->firstOrFail()->user()->firstOrFail();
        $this->actingAsUser($owner);
        $roleId = $this->postJson($this->orgUrl($this->org, 'roles'), ['name' => 'Used', 'permissions' => ['events.view']])->json('data.id');
        [, $m] = $this->addMember($this->org, ['scanner']);
        $this->putJson($this->orgUrl($this->org, "members/{$m->public_id}/roles"), ['role_ids' => [$roleId]])->assertOk();

        $this->deleteJson($this->orgUrl($this->org, 'roles/'.$roleId))->assertConflict()->assertJsonPath('error.code', 'role_in_use');
    }

    public function test_last_owner_is_protected_and_self_suspension_is_refused(): void
    {
        $ownerMembership = $this->org->memberships()->orderBy('id')->firstOrFail();
        $owner = $ownerMembership->user()->firstOrFail();
        $scanner = Role::query()->assignableIn($this->org)->where('key', 'scanner')->value('public_id');
        $this->actingAsUser($owner);

        $this->putJson($this->orgUrl($this->org, "members/{$ownerMembership->public_id}/roles"), ['role_ids' => [$scanner]])
            ->assertConflict()->assertJsonPath('error.code', 'last_owner');
        $this->patchJson($this->orgUrl($this->org, "members/{$ownerMembership->public_id}"), ['status' => 'suspended'])
            ->assertConflict()->assertJsonPath('error.code', 'cannot_change_own_membership');

        // With a second owner, the first can step down.
        [$second, $secondMembership] = $this->addMember($this->org, ['organization_owner']);
        $this->putJson($this->orgUrl($this->org, "members/{$ownerMembership->public_id}/roles"), ['role_ids' => [$scanner]])->assertOk();

        // The remaining owner cannot be revoked by an admin, nor demote themselves.
        $this->actingAsUser($second);
        $this->putJson($this->orgUrl($this->org, "members/{$secondMembership->public_id}/roles"), ['role_ids' => [$scanner]])
            ->assertConflict()->assertJsonPath('error.code', 'last_owner');
    }

    public function test_member_status_changes_and_revocation(): void
    {
        $owner = $this->org->memberships()->orderBy('id')->firstOrFail()->user()->firstOrFail();
        [$user, $membership] = $this->addMember($this->org, ['scanner']);
        $this->actingAsUser($owner);

        $this->patchJson($this->orgUrl($this->org, "members/{$membership->public_id}"), ['status' => 'suspended'])->assertOk()->assertJsonPath('data.attributes.status', 'suspended');
        $this->patchJson($this->orgUrl($this->org, "members/{$membership->public_id}"), ['status' => 'active'])->assertOk();
        $this->deleteJson($this->orgUrl($this->org, "members/{$membership->public_id}"))->assertOk()->assertJsonPath('data.attributes.status', 'revoked');
        $this->patchJson($this->orgUrl($this->org, "members/{$membership->public_id}"), ['status' => 'active'])
            ->assertConflict()->assertJsonPath('error.code', 'membership_revoked');

        $this->assertSame(MembershipStatus::Revoked, $membership->refresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'membership.revoked', 'target_id' => $membership->public_id]);

        $this->actingAsUser($user);
        $this->getJson($this->orgUrl($this->org))->assertNotFound();
    }

    public function test_api_key_cannot_use_user_management_endpoints(): void
    {
        [$key] = $this->apiKey($this->org, ApiScope::all());

        $this->getJson($this->orgUrl($this->org, 'members'), ['X-API-Key' => $key])
            ->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
        $this->postJson($this->orgUrl($this->org, 'api-credentials'), ['name' => 'x', 'scopes' => ['organization:read']], ['X-API-Key' => $key])
            ->assertForbidden();
    }
}
