<?php

declare(strict_types=1);

namespace App\Domain\Identity\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\EmailAddress;
use App\Domain\Identity\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class RegistrationService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, email: string, password: string, locale?: string}  $data
     */
    public function register(array $data): User
    {
        $email = EmailAddress::normalize($data['email']);

        try {
            $user = DB::transaction(function () use ($data, $email): User {
                $user = new User;
                $user->forceFill([
                    'name' => $data['name'],
                    'email' => $email,
                    'password' => $data['password'],
                    'locale' => $data['locale'] ?? app()->getLocale(),
                    'status' => UserStatus::Active,
                ])->save();

                $this->audit->record(new AuditEntry('auth.registered', ActorType::User, $user->id, targetType: 'user', targetId: $user->public_id));

                return $user->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            // The unique index on the normalized address is the source of truth
            // (also under concurrent registrations).
            throw new ApiException('email_taken', __('auth.email_taken'), 422, ['fields' => ['email' => [__('auth.email_taken')]]]);
        }

        event(new Registered($user));

        return $user;
    }
}
