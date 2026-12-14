<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Organizations\Models\Organization;
use App\Models\User;

final class OrganizationPolicy extends TenantPolicy
{
    public function view(?User $user, Organization $organization): bool
    {
        // API credentials reach this only through the organization:read scope.
        $context = $this->context();

        return $context->organizationId() === $organization->id
            && ($context->credential() !== null || $context->allows(Permission::ORGANIZATION_VIEW));
    }

    public function update(?User $user, Organization $organization): bool
    {
        return $this->context()->organizationId() === $organization->id && $this->allows(Permission::ORGANIZATION_UPDATE);
    }

    public function manageSecurity(?User $user, Organization $organization): bool
    {
        return $this->context()->organizationId() === $organization->id && $this->allows(Permission::ORGANIZATION_MANAGE_SECURITY);
    }

    public function close(?User $user, Organization $organization): bool
    {
        return $this->context()->organizationId() === $organization->id && $this->allows(Permission::ORGANIZATION_CLOSE);
    }

    public function viewAuditLog(?User $user, Organization $organization): bool
    {
        return $this->context()->organizationId() === $organization->id && $this->allows(Permission::AUDIT_VIEW);
    }
}
