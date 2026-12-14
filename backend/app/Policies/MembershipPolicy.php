<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Organizations\Models\Membership;
use App\Models\User;

final class MembershipPolicy extends TenantPolicy
{
    public function viewAny(?User $user): bool
    {
        return $this->allows(Permission::MEMBERS_VIEW);
    }

    public function view(?User $user, Membership $membership): bool
    {
        return $this->ownsAndAllows($membership, Permission::MEMBERS_VIEW);
    }

    public function update(?User $user, Membership $membership): bool
    {
        return $this->ownsAndAllows($membership, Permission::MEMBERS_MANAGE);
    }

    public function assignRoles(?User $user, Membership $membership): bool
    {
        return $this->ownsAndAllows($membership, Permission::MEMBERS_ASSIGN_ROLES);
    }

    public function export(?User $user): bool
    {
        return $this->allows(Permission::DATA_EXPORT);
    }
}
