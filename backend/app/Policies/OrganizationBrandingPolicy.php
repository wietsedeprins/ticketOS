<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Models\User;

final class OrganizationBrandingPolicy extends TenantPolicy
{
    public function view(?User $user): bool
    {
        return $this->allows(Permission::ORGANIZATION_VIEW);
    }

    public function update(?User $user): bool
    {
        return $this->allows(Permission::ORGANIZATION_UPDATE);
    }
}
