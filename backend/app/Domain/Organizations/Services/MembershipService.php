<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Authorization\Services\OwnershipGuard;
use App\Domain\Authorization\Services\PermissionResolver;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Suspend, reactivate and revoke memberships. Access checks read the
 * membership status on every request, so changes take effect immediately.
 */
final class MembershipService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly OwnershipGuard $ownership,
        private readonly PermissionResolver $permissions,
    ) {}

    public function changeStatus(TenantContext $context, Membership $membership, MembershipStatus $status): Membership
    {
        if ($context->membership()?->id === $membership->id && $status !== MembershipStatus::Active) {
            throw new ApiException('cannot_change_own_membership', __('organizations.cannot_change_own_membership'), 409);
        }

        if ($membership->status === MembershipStatus::Revoked && $status !== MembershipStatus::Revoked) {
            // A revoked member must be invited again (fresh consent + roles).
            throw new ApiException('membership_revoked', __('organizations.membership_revoked'), 409);
        }

        return DB::transaction(function () use ($context, $membership, $status): Membership {
            $this->ownership->lockOrganization($context->organization());

            // Nobody can act on a member who holds permissions they lack
            // themselves (e.g. an admin cannot suspend an owner).
            if (array_diff($this->permissions->forMembership($membership), $context->permissions()) !== []) {
                throw new ApiException('privilege_escalation', __('organizations.privilege_escalation'), 403);
            }

            if ($status !== MembershipStatus::Active) {
                $this->ownership->assertNotLastOwner($membership);
            }

            $before = ['status' => $membership->status->value];
            $membership->forceFill(['status' => $status])->save();

            $this->audit->record(AuditEntry::inTenant(
                $context,
                $status === MembershipStatus::Revoked ? 'membership.revoked' : 'membership.status_changed',
                'membership',
                $membership->public_id,
                $before,
                ['status' => $status->value],
            ));

            return $membership;
        });
    }
}
