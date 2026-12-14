<?php

declare(strict_types=1);

namespace App\Domain\SupportAccess\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Authorization\Permission;
use App\Domain\Authorization\Services\PermissionResolver;
use App\Domain\Organizations\Models\Organization;
use App\Domain\SupportAccess\Models\SupportSession;
use App\Domain\SupportAccess\SupportAccessLevel;
use App\Domain\SupportAccess\SupportSessionStatus;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Support\Correlation\RequestMetadata;
use Illuminate\Support\Facades\DB;

/**
 * Platform support mode (PRD §4.12): a platform operator gets temporary,
 * reasoned and fully audited access to one organization.
 *
 * - A reason and an access level are mandatory; read-write needs an extra
 *   platform permission.
 * - Sessions expire automatically (max ticketos.support.max_minutes); an
 *   expired session is refused on the next request and closed by the
 *   scheduler (support:expire-sessions).
 * - One active session per operator and organization.
 * - Every request made in support mode is audited (AuditSupportRequest).
 */
final class SupportSessionService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PermissionResolver $permissions,
    ) {}

    public function start(User $operator, Organization $organization, string $reason, SupportAccessLevel $level, int $minutes): SupportSession
    {
        $required = $level === SupportAccessLevel::ReadWrite ? Permission::PLATFORM_SUPPORT_WRITE : Permission::PLATFORM_SUPPORT_READ;

        if (! in_array($required, $this->permissions->forPlatformUser($operator), true)) {
            throw new ApiException('forbidden', __('errors.forbidden'), 403);
        }

        $minutes = max(1, min($minutes, (int) config('ticketos.support.max_minutes')));

        return DB::transaction(function () use ($operator, $organization, $reason, $level, $minutes): SupportSession {
            // Serialise starts for this operator so only one active session per organization exists.
            User::query()->whereKey($operator->id)->lockForUpdate()->first();

            $this->expireStale();

            $active = SupportSession::query()
                ->where('operator_user_id', $operator->id)
                ->where('organization_id', $organization->id)
                ->where('status', SupportSessionStatus::Active->value)
                ->exists();

            if ($active) {
                throw new ApiException('support_session_already_active', __('support.already_active'), 409);
            }

            $userAgent = RequestMetadata::userAgent();

            $session = new SupportSession;
            $session->forceFill([
                'operator_user_id' => $operator->id,
                'organization_id' => $organization->id,
                'reason' => $reason,
                'access_level' => $level,
                'started_at' => now(),
                'expires_at' => now()->addMinutes($minutes),
                'ip_address' => RequestMetadata::ip(),
                'device_fingerprint' => $userAgent !== null ? hash('sha256', $userAgent) : null,
                'status' => SupportSessionStatus::Active,
            ])->save();

            $this->audit->record(new AuditEntry(
                'support_session.started',
                ActorType::PlatformOperator,
                $operator->id,
                $organization->id,
                'support_session',
                $session->public_id,
                $reason,
                after: ['access_level' => $level->value, 'expires_at' => $session->expires_at->toIso8601String()],
                supportSessionId: $session->id,
            ));

            return $session->refresh();
        });
    }

    public function end(User $operator, SupportSession $session): SupportSession
    {
        if ($session->operator_user_id !== $operator->id) {
            throw new ApiException('not_found', __('errors.not_found'), 404);
        }

        return DB::transaction(function () use ($session): SupportSession {
            /** @var SupportSession $locked */
            $locked = SupportSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== SupportSessionStatus::Active) {
                return $locked; // idempotent
            }

            $this->close($locked, SupportSessionStatus::Ended, 'operator_ended');

            return $locked;
        });
    }

    /**
     * Closes all active sessions past their expiry. Returns the number closed.
     */
    public function expireStale(): int
    {
        $closed = 0;

        SupportSession::query()
            ->where('status', SupportSessionStatus::Active->value)
            ->where('expires_at', '<=', now())
            ->lockForUpdate()
            ->get()
            ->each(function (SupportSession $session) use (&$closed): void {
                $this->close($session, SupportSessionStatus::Expired, 'expired');
                $closed++;
            });

        return $closed;
    }

    private function close(SupportSession $session, SupportSessionStatus $status, string $endReason): void
    {
        $session->forceFill([
            'status' => $status,
            'ended_at' => $status === SupportSessionStatus::Expired ? $session->expires_at : now(),
            'end_reason' => $endReason,
        ])->save();

        $this->audit->record(new AuditEntry(
            $status === SupportSessionStatus::Expired ? 'support_session.expired' : 'support_session.ended',
            $status === SupportSessionStatus::Expired ? ActorType::System : ActorType::PlatformOperator,
            $status === SupportSessionStatus::Expired ? null : $session->operator_user_id,
            $session->organization_id,
            'support_session',
            $session->public_id,
            after: ['status' => $status->value],
            supportSessionId: $session->id,
        ));
    }
}
