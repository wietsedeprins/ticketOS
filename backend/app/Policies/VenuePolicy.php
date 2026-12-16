<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Events\Models\Venue;
use App\Models\User;

final class VenuePolicy extends TenantPolicy
{
    public function viewAny(?User $user): bool
    {
        return $this->isCredential() || $this->allows(Permission::EVENTS_VIEW);
    }

    public function view(?User $user, Venue $venue): bool
    {
        return $this->owns($venue) && ($this->isCredential() || $this->allows(Permission::EVENTS_VIEW));
    }

    public function create(?User $user): bool
    {
        return $this->isCredential() || $this->allows(Permission::EVENTS_MANAGE);
    }

    public function update(?User $user, Venue $venue): bool
    {
        return $this->owns($venue) && ($this->isCredential() || $this->allows(Permission::EVENTS_MANAGE));
    }
}
