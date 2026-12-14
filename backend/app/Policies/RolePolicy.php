<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Models\Role;
use App\Domain\Authorization\Permission;
use App\Models\User;

final class RolePolicy extends TenantPolicy
{
    public function viewAny(?User $user): bool
    {
        return $this->allows(Permission::ROLES_VIEW);
    }

    public function create(?User $user): bool
    {
        return $this->allows(Permission::ROLES_MANAGE);
    }

    /** Only this organization's own custom roles; templates are read-only. */
    public function update(?User $user, Role $role): bool
    {
        return $role->organization_id !== null && $this->ownsAndAllows($role, Permission::ROLES_MANAGE);
    }

    public function delete(?User $user, Role $role): bool
    {
        return $this->update($user, $role);
    }
}
