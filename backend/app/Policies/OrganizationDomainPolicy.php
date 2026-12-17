<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Storefront\Models\OrganizationDomain;
use App\Models\User;

/** Webshop domains and branding are organization settings. */
final class OrganizationDomainPolicy extends TenantPolicy
{
    public function viewAny(?User $user): bool
    {
        return $this->allows(Permission::ORGANIZATION_VIEW);
    }

    public function create(?User $user): bool
    {
        return $this->allows(Permission::ORGANIZATION_UPDATE);
    }

    public function update(?User $user, OrganizationDomain $domain): bool
    {
        return $this->ownsAndAllows($domain, Permission::ORGANIZATION_UPDATE);
    }

    public function delete(?User $user, OrganizationDomain $domain): bool
    {
        return $this->ownsAndAllows($domain, Permission::ORGANIZATION_UPDATE);
    }
}
