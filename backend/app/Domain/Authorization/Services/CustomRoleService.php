<?php

declare(strict_types=1);

namespace App\Domain\Authorization\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Authorization\Models\AccessPermission;
use App\Domain\Authorization\Models\Role;
use App\Domain\Authorization\PermissionCatalog;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Organization-defined roles: a named set of organization permissions.
 * Built-in templates (is_system) cannot be changed by organizations. An
 * actor can only put permissions in a role that they hold themselves.
 */
final class CustomRoleService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $permissionKeys
     */
    public function create(TenantContext $context, string $name, ?string $description, array $permissionKeys): Role
    {
        $permissions = $this->resolvePermissions($context, $permissionKeys);

        return DB::transaction(function () use ($context, $name, $description, $permissions): Role {
            $role = new Role;
            $role->forceFill([
                'organization_id' => $context->organizationId(),
                'key' => $this->uniqueKey($context, $name),
                'name' => $name,
                'description' => $description,
                'scope_type' => PermissionCatalog::SCOPE_ORGANIZATION,
                'is_system' => false,
            ])->save();

            $role->permissions()->sync($permissions->pluck('id'));

            $this->audit->record(AuditEntry::inTenant($context, 'role.created', 'role', $role->public_id, after: [
                'name' => $name, 'permissions' => $permissions->pluck('key')->sort()->values()->all(),
            ]));

            return $role->load('permissions');
        });
    }

    /**
     * @param  list<string>|null  $permissionKeys
     */
    public function update(TenantContext $context, Role $role, ?string $name, ?string $description, ?array $permissionKeys): Role
    {
        $this->assertEditable($context, $role);

        return DB::transaction(function () use ($context, $role, $name, $description, $permissionKeys): Role {
            $role->load('permissions');
            $before = ['name' => $role->name, 'description' => $role->description, 'permissions' => $role->permissions->pluck('key')->sort()->values()->all()];

            if ($permissionKeys !== null) {
                // The actor must also hold the permissions being removed,
                // otherwise a lower admin could strip a higher role.
                $this->assertHeld($context, array_merge($permissionKeys, $before['permissions']));
                $role->permissions()->sync($this->resolvePermissions($context, $permissionKeys)->pluck('id'));
            }

            $role->forceFill(array_filter(['name' => $name, 'description' => $description], static fn ($v) => $v !== null))->save();
            $role->load('permissions');

            $this->audit->record(AuditEntry::inTenant($context, 'role.updated', 'role', $role->public_id, $before, [
                'name' => $role->name, 'description' => $role->description, 'permissions' => $role->permissions->pluck('key')->sort()->values()->all(),
            ]));

            return $role;
        });
    }

    public function delete(TenantContext $context, Role $role): void
    {
        $this->assertEditable($context, $role);

        DB::transaction(function () use ($context, $role): void {
            $inUse = DB::table('membership_roles')->where('role_id', $role->id)->exists()
                || DB::table('organization_invitation_roles')->where('role_id', $role->id)->exists();

            if ($inUse) {
                throw new ApiException('role_in_use', __('organizations.role_in_use'), 409);
            }

            $this->assertHeld($context, $role->permissions()->pluck('key')->all());

            $this->audit->record(AuditEntry::inTenant($context, 'role.deleted', 'role', $role->public_id, before: ['name' => $role->name]));
            $role->delete();
        });
    }

    /**
     * @param  list<string>  $keys
     * @return Collection<int, AccessPermission>
     */
    private function resolvePermissions(TenantContext $context, array $keys): Collection
    {
        $keys = array_values(array_unique($keys));
        $permissions = AccessPermission::query()
            ->whereIn('key', $keys)
            ->where('scope_type', PermissionCatalog::SCOPE_ORGANIZATION)
            ->get();

        if ($permissions->count() !== count($keys)) {
            throw new ApiException('unknown_permission', __('organizations.unknown_permission'), 422, ['fields' => ['permissions' => [__('organizations.unknown_permission')]]]);
        }

        $this->assertHeld($context, $keys);

        return $permissions;
    }

    /**
     * @param  list<string>  $keys
     */
    private function assertHeld(TenantContext $context, array $keys): void
    {
        if (array_diff($keys, $context->permissions()) !== []) {
            throw new ApiException('privilege_escalation', __('organizations.privilege_escalation'), 403);
        }
    }

    private function assertEditable(TenantContext $context, Role $role): void
    {
        // Templates and roles of other organizations are never editable here.
        if ($role->is_system || $role->organization_id !== $context->organizationId()) {
            throw new ApiException('role_not_editable', __('organizations.role_not_editable'), 403);
        }
    }

    private function uniqueKey(TenantContext $context, string $name): string
    {
        $base = 'custom_'.(Str::limit(Str::snake(Str::ascii($name)), 40, '') ?: 'role');
        $key = $base;

        while (Role::query()->where('organization_id', $context->organizationId())->where('key', $key)->exists()) {
            $key = $base.'_'.Str::lower(Str::random(4));
        }

        return $key;
    }
}
