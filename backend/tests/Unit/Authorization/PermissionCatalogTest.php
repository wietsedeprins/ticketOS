<?php

declare(strict_types=1);

namespace Tests\Unit\Authorization;

use App\Domain\ApiCredentials\ApiScope;
use App\Domain\Authorization\PermissionCatalog;
use Tests\TestCase;

/**
 * Structural rules of the code-defined permission catalog. The catalog is
 * the single source for the role/permission matrix document.
 */
final class PermissionCatalogTest extends TestCase
{
    public function test_role_templates_only_reference_known_permissions_of_their_scope(): void
    {
        $permissions = PermissionCatalog::permissions();

        foreach (PermissionCatalog::roleTemplates() as $key => $template) {
            $this->assertNotEmpty($template['permissions'], "{$key} grants nothing.");

            foreach ($template['permissions'] as $permission) {
                $this->assertArrayHasKey($permission, $permissions, "{$key} references unknown {$permission}.");
                $this->assertSame($template['scope'], $permissions[$permission]['scope'], "{$key} mixes scopes via {$permission}.");
            }
        }
    }

    public function test_owner_holds_every_organization_permission(): void
    {
        $orgPermissions = array_keys(array_filter(PermissionCatalog::permissions(), static fn (array $p) => $p['scope'] === 'organization'));
        $owner = PermissionCatalog::roleTemplates()[PermissionCatalog::ownerRoleKey()];

        $this->assertEqualsCanonicalizing($orgPermissions, $owner['permissions']);
    }

    public function test_partner_and_seller_templates_hold_no_staff_only_permission(): void
    {
        $permissions = PermissionCatalog::permissions();

        foreach (['external_partner', 'ticket_seller'] as $key) {
            foreach (PermissionCatalog::roleTemplates()[$key]['permissions'] as $permission) {
                $this->assertFalse($permissions[$permission]['staff_only'], "{$key} must not hold staff-only {$permission}.");
            }
        }
    }

    public function test_administrative_permissions_are_staff_only(): void
    {
        $permissions = PermissionCatalog::permissions();

        foreach (['organization.close', 'organization.manage_security', 'members.manage', 'members.assign_roles', 'roles.manage', 'api_credentials.manage', 'audit.view'] as $permission) {
            $this->assertTrue($permissions[$permission]['staff_only'], "{$permission} should be staff-only.");
        }
    }

    public function test_only_the_owner_may_close_the_organization(): void
    {
        foreach (PermissionCatalog::roleTemplates() as $key => $template) {
            $this->assertSame(
                $key === PermissionCatalog::ownerRoleKey(),
                in_array('organization.close', $template['permissions'], true),
                "Unexpected organization.close on {$key}.",
            );
        }
    }

    public function test_api_scopes_are_unique_and_well_formed(): void
    {
        $scopes = ApiScope::all();
        $this->assertSame($scopes, array_values(array_unique($scopes)));

        foreach ($scopes as $scope) {
            $this->assertMatchesRegularExpression('/^[a-z_]+:[a-z_]+$/', $scope);
        }
    }
}
