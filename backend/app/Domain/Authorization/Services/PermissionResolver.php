<?php

declare(strict_types=1);

namespace App\Domain\Authorization\Services;

use App\Domain\Authorization\PermissionCatalog;
use App\Domain\Organizations\Models\Membership;
use App\Domain\SupportAccess\Models\SupportSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Computes effective permissions from the database on every request, so a
 * role change, suspension or revocation takes effect immediately.
 */
final class PermissionResolver
{
    /**
     * Organization-wide permissions of the membership, plus (when an event
     * is given) permissions granted for that event only. Inactive
     * memberships have no permissions. Non-staff memberships never get
     * staff_only permissions, even if a role would contain them.
     *
     * @return list<string>
     */
    public function forMembership(Membership $membership, ?int $eventId = null): array
    {
        if (! $membership->isActive()) {
            return [];
        }

        $query = DB::table('membership_roles')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'membership_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('membership_roles.membership_id', $membership->id)
            ->where('permissions.scope_type', PermissionCatalog::SCOPE_ORGANIZATION)
            ->where(static function ($q) use ($eventId): void {
                $q->whereNull('membership_roles.event_id');

                if ($eventId !== null) {
                    // Event-scoped grants only count for event-scopable permissions.
                    $q->orWhere(static function ($q) use ($eventId): void {
                        $q->where('membership_roles.event_id', $eventId)->where('permissions.event_scopable', true);
                    });
                }
            });

        if (! $membership->kind->isStaff()) {
            $query->where('permissions.staff_only', false);
        }

        return $query->distinct()->orderBy('permissions.key')->pluck('permissions.key')->all();
    }

    /**
     * IDs of the events for which the membership holds $permission through an
     * event-scoped grant (organization-wide grants are not listed).
     *
     * @return list<int>
     */
    public function eventIdsGranting(Membership $membership, string $permission): array
    {
        if (! $membership->isActive()) {
            return [];
        }

        $query = DB::table('membership_roles')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'membership_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('membership_roles.membership_id', $membership->id)
            ->whereNotNull('membership_roles.event_id')
            ->where('permissions.key', $permission)
            ->where('permissions.event_scopable', true);

        if (! $membership->kind->isStaff()) {
            $query->where('permissions.staff_only', false);
        }

        return array_map('intval', $query->distinct()->pluck('membership_roles.event_id')->all());
    }

    /**
     * @return list<string>
     */
    public function forPlatformUser(User $user): array
    {
        if (! $user->isActive()) {
            return [];
        }

        return DB::table('user_platform_roles')
            ->join('roles', 'roles.id', '=', 'user_platform_roles.role_id')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('user_platform_roles.user_id', $user->id)
            ->where('roles.scope_type', PermissionCatalog::SCOPE_PLATFORM)
            ->where('permissions.scope_type', PermissionCatalog::SCOPE_PLATFORM)
            ->distinct()
            ->orderBy('permissions.key')
            ->pluck('permissions.key')
            ->all();
    }

    /**
     * Organization permissions available inside a support session, from
     * config (ticketos.support.permissions). Finance and API-secret
     * permissions are never part of support mode.
     *
     * @return list<string>
     */
    public function forSupportSession(SupportSession $session): array
    {
        if (! $session->isActive()) {
            return [];
        }

        /** @var list<string> $permissions */
        $permissions = config('ticketos.support.permissions.'.$session->access_level->value, []);

        return array_values($permissions);
    }
}
