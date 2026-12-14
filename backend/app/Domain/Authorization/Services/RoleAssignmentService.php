<?php

declare(strict_types=1);

namespace App\Domain\Authorization\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Authorization\Models\Role;
use App\Domain\Authorization\PermissionCatalog;
use App\Domain\Organizations\Models\Invitation;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the organization-wide roles of a membership.
 *
 * Least privilege rules:
 * - Only roles of this organization (templates or own custom roles).
 * - No privilege escalation: the actor must already hold every permission
 *   of each role that is added or removed (so only owners grant or remove
 *   the owner role).
 * - Partner and external-seller memberships cannot receive roles that
 *   contain staff-only permissions.
 * - The last active owner cannot lose the owner role.
 */
final class RoleAssignmentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly OwnershipGuard $ownership,
    ) {}

    /**
     * @param  list<string>  $rolePublicIds
     * @return Collection<int, Role>
     */
    public function resolveAssignableRoles(TenantContext $context, array $rolePublicIds): Collection
    {
        $rolePublicIds = array_values(array_unique($rolePublicIds));

        $roles = Role::query()
            ->assignableIn($context->organization())
            ->whereIn('public_id', $rolePublicIds)
            ->with('permissions')
            ->get();

        if ($roles->count() !== count($rolePublicIds)) {
            // Roles of other organizations are indistinguishable from unknown ones.
            throw new ApiException('unknown_role', __('organizations.unknown_role'), 422, ['fields' => ['role_ids' => [__('organizations.unknown_role')]]]);
        }

        return $roles;
    }

    /**
     * @param  Collection<int, Role>  $roles
     */
    public function assertActorMayGrant(TenantContext $context, Collection $roles): void
    {
        $held = $context->permissions();

        foreach ($roles as $role) {
            $missing = array_diff($role->permissions->pluck('key')->all(), $held);

            if ($missing !== []) {
                throw new ApiException('privilege_escalation', __('organizations.privilege_escalation'), 403, ['role_id' => $role->public_id]);
            }
        }
    }

    /**
     * @param  Collection<int, Role>  $roles
     */
    public function assertCompatibleWithKind(Membership|Invitation $subject, Collection $roles): void
    {
        if ($subject->kind->isStaff()) {
            return;
        }

        foreach ($roles as $role) {
            if ($role->permissions->contains(static fn ($p): bool => $p->staff_only)) {
                throw new ApiException('role_not_allowed_for_kind', __('organizations.role_not_allowed_for_kind'), 422, ['role_id' => $role->public_id, 'kind' => $subject->kind->value]);
            }
        }
    }

    /**
     * @param  list<string>  $rolePublicIds
     */
    public function sync(TenantContext $context, Membership $membership, array $rolePublicIds): Membership
    {
        $newRoles = $this->resolveAssignableRoles($context, $rolePublicIds);
        $this->assertCompatibleWithKind($membership, $newRoles);

        return DB::transaction(function () use ($context, $membership, $newRoles): Membership {
            $this->ownership->lockOrganization($context->organization());

            $currentRoles = $membership->roles()->wherePivotNull('event_id')->with('permissions')->get();
            $added = $newRoles->whereNotIn('id', $currentRoles->pluck('id'));
            $removed = $currentRoles->whereNotIn('id', $newRoles->pluck('id'));

            $this->assertActorMayGrant($context, $added->merge($removed));

            $ownerKey = PermissionCatalog::ownerRoleKey();
            $losesOwner = $removed->contains(static fn (Role $r): bool => $r->organization_id === null && $r->key === $ownerKey);

            if ($losesOwner) {
                $this->ownership->assertNotLastOwner($membership);
            }

            $before = $currentRoles->pluck('key')->sort()->values()->all();

            DB::table('membership_roles')
                ->where('membership_id', $membership->id)
                ->whereNull('event_id')
                ->whereIn('role_id', $removed->pluck('id'))
                ->delete();

            foreach ($added as $role) {
                $membership->roles()->attach($role->id, ['assigned_by' => $context->user()?->id]);
            }

            $this->audit->record(AuditEntry::inTenant(
                $context,
                'membership.roles_changed',
                'membership',
                $membership->public_id,
                ['roles' => $before],
                ['roles' => $newRoles->pluck('key')->sort()->values()->all()],
            ));

            return $membership;
        });
    }
}
