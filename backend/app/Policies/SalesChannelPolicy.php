<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Ticketing\Models\SalesChannel;
use App\Models\User;

final class SalesChannelPolicy extends TenantPolicy
{
    public function viewAny(?User $user): bool
    {
        return $this->isCredential() || $this->allows(Permission::EVENTS_VIEW);
    }

    /** Channel configuration is organization configuration; no API keys (route has no scope). */
    public function create(?User $user): bool
    {
        return $this->allows(Permission::ORGANIZATION_UPDATE);
    }

    public function update(?User $user, SalesChannel $channel): bool
    {
        return $this->ownsAndAllows($channel, Permission::ORGANIZATION_UPDATE);
    }
}
