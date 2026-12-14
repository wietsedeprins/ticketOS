<?php

declare(strict_types=1);

namespace App\Domain\Identity\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The reset link points to the organizer app and only carries the token:
 * no e-mail address (personal data) in URLs. The user re-enters the address.
 */
final class ResetPasswordNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] private readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = config('ticketos.frontend.organizer_url').'/reset-password?token='.urlencode($this->token);

        return (new MailMessage)
            ->subject(__('auth_mail.reset.subject'))
            ->line(__('auth_mail.reset.intro'))
            ->action(__('auth_mail.reset.action'), $url)
            ->line(__('auth_mail.reset.outro', ['minutes' => config('auth.passwords.users.expire')]));
    }
}
