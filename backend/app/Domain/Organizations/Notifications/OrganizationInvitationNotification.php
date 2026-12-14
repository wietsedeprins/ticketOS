<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invitation e-mail. The link carries only the random token; the invitee
 * logs in (or registers) with the invited address and accepts.
 */
final class OrganizationInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $organizationName,
        #[\SensitiveParameter] public readonly string $token,
        string $locale,
    ) {
        $this->locale($locale);
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = config('ticketos.frontend.organizer_url').'/invitations/accept?token='.urlencode($this->token);

        return (new MailMessage)
            ->subject(__('auth_mail.invitation.subject', ['organization' => $this->organizationName]))
            ->line(__('auth_mail.invitation.intro', ['organization' => $this->organizationName]))
            ->action(__('auth_mail.invitation.action'), $url)
            ->line(__('auth_mail.invitation.outro', ['days' => config('ticketos.organizations.invitation_ttl_days')]));
    }
}
