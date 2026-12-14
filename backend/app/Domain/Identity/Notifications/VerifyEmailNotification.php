<?php

declare(strict_types=1);

namespace App\Domain\Identity\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Queued encrypted (ShouldBeEncrypted): tokens never sit in plaintext in
 * Redis or failed_jobs.
 *
 * Sends a temporary signed link to the API. The link contains the user's
 * public ID and a hash of the e-mail address, never the address itself.
 */
final class VerifyEmailNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute(
            'api.v1.auth.email.verify',
            now()->addMinutes((int) config('ticketos.auth.email_verification_ttl_minutes')),
            ['user' => $notifiable->public_id, 'hash' => sha1($notifiable->email)],
        );

        return (new MailMessage)
            ->subject(__('auth_mail.verify.subject'))
            ->line(__('auth_mail.verify.intro'))
            ->action(__('auth_mail.verify.action'), $url)
            ->line(__('auth_mail.verify.outro'));
    }
}
