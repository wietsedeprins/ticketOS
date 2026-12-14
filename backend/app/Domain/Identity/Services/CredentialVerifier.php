<?php

declare(strict_types=1);

namespace App\Domain\Identity\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\EmailAddress;
use App\Domain\Identity\Mfa\MfaService;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Checks e-mail + password (+ MFA code) for both the web session login and
 * the mobile token login.
 *
 * - Unknown e-mail and wrong password give the same error, and a dummy hash
 *   check keeps the timing similar (no user enumeration).
 * - With MFA enabled, a correct password without code yields "mfa_required";
 *   the client repeats the request with mfa_code. No session or token is
 *   issued before the second factor succeeds.
 */
final class CredentialVerifier
{
    public function __construct(
        private readonly MfaService $mfa,
        private readonly AuditLogger $audit,
    ) {}

    public function verify(string $email, #[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $mfaCode, string $channel): User
    {
        /** @var User|null $user */
        $user = User::query()->where('email', EmailAddress::normalize($email))->first();

        if ($user === null) {
            // Burn comparable time so response timing does not reveal accounts.
            Hash::check($password, self::dummyHash());
            $this->audit->record(new AuditEntry('auth.login.failed', ActorType::User, after: ['channel' => $channel, 'reason' => 'invalid_credentials']));

            throw $this->invalidCredentials();
        }

        if (! Hash::check($password, $user->password)) {
            $this->recordFailure($user, $channel, 'invalid_credentials');

            throw $this->invalidCredentials();
        }

        if (! $user->isActive()) {
            $this->recordFailure($user, $channel, 'account_blocked');

            throw new ApiException('account_blocked', __('auth.account_blocked'), 403);
        }

        if ($user->mfa_enabled) {
            if ($mfaCode === null || $mfaCode === '') {
                throw new ApiException('mfa_required', __('auth.mfa_required'), 401);
            }

            if (! $this->mfa->verify($user, $mfaCode)) {
                $this->recordFailure($user, $channel, 'invalid_mfa_code');

                throw new ApiException('invalid_mfa_code', __('auth.invalid_mfa_code'), 401);
            }
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $this->audit->record(new AuditEntry(
            'auth.login.succeeded',
            ActorType::User,
            $user->id,
            targetType: 'user',
            targetId: $user->public_id,
            after: ['channel' => $channel, 'mfa' => $user->mfa_enabled],
        ));

        return $user;
    }

    private function recordFailure(User $user, string $channel, string $reason): void
    {
        $this->audit->record(new AuditEntry(
            'auth.login.failed',
            ActorType::User,
            targetType: 'user',
            targetId: $user->public_id,
            after: ['channel' => $channel, 'reason' => $reason],
        ));
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('ticketos-timing-equalizer');
    }

    private function invalidCredentials(): ApiException
    {
        return new ApiException('invalid_credentials', __('auth.failed'), 401);
    }
}
