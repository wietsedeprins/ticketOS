<?php

declare(strict_types=1);

namespace App\Domain\Authorization\Services;

use App\Domain\Authorization\PermissionCatalog;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * An organization must always keep at least one active owner. Callers run
 * inside a transaction and lock the organization row first, so two
 * concurrent demotions cannot both pass the check.
 */
final class OwnershipGuard
{
    public function lockOrganization(Organization $organization): void
    {
        Organization::query()->whereKey($organization->id)->lockForUpdate()->first();
    }

    public function isOwner(Membership $membership): bool
    {
        return DB::table('membership_roles')
            ->join('roles', 'roles.id', '=', 'membership_roles.role_id')
            ->where('membership_roles.membership_id', $membership->id)
            ->whereNull('membership_roles.event_id')
            ->whereNull('roles.organization_id')
            ->where('roles.key', PermissionCatalog::ownerRoleKey())
            ->exists();
    }

    /**
     * Throws when $membership is an active owner and no other active owner
     * would remain after it loses ownership or access.
     */
    public function assertNotLastOwner(Membership $membership): void
    {
        if ($membership->status !== MembershipStatus::Active || ! $this->isOwner($membership)) {
            return;
        }

        $otherOwners = DB::table('organization_memberships')
            ->join('membership_roles', 'membership_roles.membership_id', '=', 'organization_memberships.id')
            ->join('roles', 'roles.id', '=', 'membership_roles.role_id')
            ->where('organization_memberships.organization_id', $membership->organization_id)
            ->where('organization_memberships.status', MembershipStatus::Active->value)
            ->where('organization_memberships.id', '!=', $membership->id)
            ->whereNull('membership_roles.event_id')
            ->whereNull('roles.organization_id')
            ->where('roles.key', PermissionCatalog::ownerRoleKey())
            ->exists();

        if (! $otherOwners) {
            throw new ApiException('last_owner', __('organizations.last_owner'), 409);
        }
    }
}
