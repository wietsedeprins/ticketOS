<?php

declare(strict_types=1);

namespace App\Domain\Identity\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\EmailAddress;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Password reset and change. Both end all other logins of the user: tokens
 * and refresh tokens are revoked, and the remember token rotates (web
 * sessions are invalidated by Sanctum's AuthenticateSession middleware,
 * which compares the password hash).
 */
final class PasswordService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function sendResetLink(string $email): void
    {
        Password::broker()->sendResetLink(['email' => EmailAddress::normalize($email)]);
    }

    public function reset(string $email, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): void
    {
        $status = Password::broker()->reset(
            ['email' => EmailAddress::normalize($email), 'token' => $token, 'password' => $password],
            function (User $user, string $password): void {
                $this->apply($user, $password, 'auth.password_reset');
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw new ApiException('invalid_reset_token', __('auth.invalid_reset_token'), 422);
        }
    }

    public function change(User $user, #[\SensitiveParameter] string $current, #[\SensitiveParameter] string $new): void
    {
        if (! Hash::check($current, $user->password)) {
            throw new ApiException('invalid_current_password', __('auth.invalid_current_password'), 422, ['fields' => ['current_password' => [__('auth.invalid_current_password')]]]);
        }

        $this->apply($user, $new, 'auth.password_changed');
    }

    private function apply(User $user, string $password, string $action): void
    {
        DB::transaction(function () use ($user, $password, $action): void {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->tokens()->delete();
            DB::table('refresh_tokens')->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);

            $this->audit->record(new AuditEntry($action, ActorType::User, $user->id, targetType: 'user', targetId: $user->public_id));
        });
    }
}
