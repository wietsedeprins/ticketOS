<?php

declare(strict_types=1);

namespace App\Domain\Authorization\Services;

use App\Domain\Authorization\Models\AccessPermission;
use App\Domain\Authorization\Models\Role;
use App\Domain\Authorization\PermissionCatalog;
use Illuminate\Support\Facades\DB;

/**
 * Syncs PermissionCatalog (code) into the permissions table and the
 * built-in role templates. Idempotent; run on every deploy
 * (`php artisan ticketos:access-sync`) and by the seeders.
 * Custom organization roles are never touched.
 */
final class AccessCatalogSynchronizer
{
    /**
     * @return array{permissions: int, roles: int}
     */
    public function sync(): array
    {
        return DB::transaction(function (): array {
            $ids = [];

            foreach (PermissionCatalog::permissions() as $key => $definition) {
                $permission = AccessPermission::query()->where('key', $key)->first() ?? new AccessPermission;
                $permission->forceFill([
                    'key' => $key,
                    'description' => $definition['description'],
                    'scope_type' => $definition['scope'],
                    'event_scopable' => $definition['event_scopable'],
                    'staff_only' => $definition['staff_only'],
                ])->save();
                $ids[$key] = $permission->id;
            }

            $roles = 0;

            foreach (PermissionCatalog::roleTemplates() as $key => $template) {
                $role = Role::query()->whereNull('organization_id')->where('key', $key)->first() ?? new Role;
                $role->forceFill([
                    'organization_id' => null,
                    'key' => $key,
                    'name' => $template['name'],
                    'description' => $template['description'],
                    'scope_type' => $template['scope'],
                    'is_system' => true,
                ])->save();

                $role->permissions()->sync(array_map(static fn (string $p): int => $ids[$p], $template['permissions']));
                $roles++;
            }

            return ['permissions' => count($ids), 'roles' => $roles];
        });
    }
}
