<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Authorization\Models\Role;
use App\Domain\Identity\EmailAddress;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Bootstrap/break-glass: grant or revoke a platform role from the server
 * console (there is no HTTP endpoint that lets an operator grant platform
 * roles to themselves). Audited as a system action.
 */
final class GrantPlatformRoleCommand extends Command
{
    protected $signature = 'ticketos:platform-role {email} {role} {--revoke} {--reason=}';

    protected $description = 'Grant (or --revoke) a platform role to a user';

    public function handle(AuditLogger $audit): int
    {
        $reason = (string) $this->option('reason');
        if (mb_strlen($reason) < 10) {
            $this->error('A --reason of at least 10 characters is required.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', EmailAddress::normalize((string) $this->argument('email')))->first();
        $role = Role::query()->platform()->where('key', (string) $this->argument('role'))->first();

        if ($user === null || $role === null) {
            $this->error('Unknown user or platform role.');

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $user->platformRoles()->detach($role->id);
        } else {
            $user->platformRoles()->syncWithoutDetaching([$role->id]);
        }

        $audit->record(new AuditEntry(
            $this->option('revoke') ? 'platform_role.revoked' : 'platform_role.granted',
            ActorType::System,
            targetType: 'user',
            targetId: $user->public_id,
            reason: $reason,
            after: ['role' => $role->key],
        ));

        $this->info(sprintf('%s %s for %s.', $this->option('revoke') ? 'Revoked' : 'Granted', $role->key, $user->public_id));

        if (! $user->mfa_enabled) {
            $this->warn('This user has no MFA yet: platform endpoints stay blocked until MFA is enabled.');
        }

        return self::SUCCESS;
    }
}
