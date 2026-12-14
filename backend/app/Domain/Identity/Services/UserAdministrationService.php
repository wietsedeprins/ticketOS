<?php

declare(strict_types=1);

namespace App\Domain\Identity\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Platform-level user administration (block/unblock). Blocking revokes all
 * tokens; web sessions are refused by EnsureUserIsActive.
 */
final class UserAdministrationService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function changeStatus(User $operator, User $user, UserStatus $status, string $reason): User
    {
        if ($operator->id === $user->id) {
            throw new ApiException('cannot_change_own_account', __('auth.cannot_change_own_account'), 409);
        }

        DB::transaction(function () use ($operator, $user, $status, $reason): void {
            $before = $user->status->value;
            $user->forceFill(['status' => $status])->save();

            if ($status === UserStatus::Blocked) {
                $user->tokens()->delete();
                DB::table('refresh_tokens')->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            }

            $this->audit->record(new AuditEntry('user.status_changed', ActorType::PlatformOperator, $operator->id, targetType: 'user', targetId: $user->public_id, reason: $reason, before: ['status' => $before], after: ['status' => $status->value]));
        });

        return $user;
    }
}
