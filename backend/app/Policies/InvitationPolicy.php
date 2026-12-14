<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Organizations\Models\Invitation;
use App\Models\User;

final class InvitationPolicy extends TenantPolicy
{
    public function viewAny(?User $user): bool
    {
        return $this->allows(Permission::MEMBERS_VIEW);
    }

    public function create(?User $user): bool
    {
        return $this->allows(Permission::MEMBERS_INVITE);
    }

    public function revoke(?User $user, Invitation $invitation): bool
    {
        return $this->ownsAndAllows($invitation, Permission::MEMBERS_MANAGE);
    }
}
