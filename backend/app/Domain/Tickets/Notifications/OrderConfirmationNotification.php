<?php

declare(strict_types=1);

namespace App\Domain\Tickets\Notifications;

use App\Domain\Events\Models\Event;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderAccessTokens;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Services\TicketPdfRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Order confirmation with the tickets as PDF attachment. Queued and
 * encrypted; it carries only the order ID, the PDF and links are built at
 * send time so a resend always shows the current tickets.
 */
final class OrderConfirmationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public readonly int $orderId, string $locale)
    {
        $this->locale($locale);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        /** @var Order $order */
        $order = Order::query()->withoutGlobalScope('tenant')->findOrFail($this->orderId);
        /** @var Event $event */
        $event = Event::query()->withoutGlobalScope('tenant')->findOrFail($order->event_id);
        $tokens = app(OrderAccessTokens::class);
        $renderer = app(TicketPdfRenderer::class);

        // The access token sits in the URL fragment: browsers never send it
        // to a server or a Referer header.
        $orderUrl = config('ticketos.frontend.storefront_url').'/orders/'.$order->public_id.'#token='.$tokens->tokenFor($order->public_id);
        $pdfUrl = URL::temporarySignedRoute('api.v1.storefront.orders.tickets-pdf', now()->addMinutes((int) config('ticketos.tickets.download_link_minutes')), ['order' => $order->public_id]);

        $mail = (new MailMessage)
            ->subject(__('orders.mail.confirmation.subject', ['event' => $event->name, 'number' => $order->order_number]))
            ->line(__('orders.mail.confirmation.intro', ['event' => $event->name]))
            ->line(__('orders.mail.confirmation.order_number', ['number' => $order->order_number]))
            ->action(__('orders.mail.confirmation.action'), $orderUrl)
            ->line(__('orders.mail.confirmation.download', ['url' => $pdfUrl]))
            ->line(__('orders.mail.confirmation.outro'));

        if ($order->tickets()->withoutGlobalScope('tenant')->where('status', TicketStatus::Active)->exists()) {
            $mail->attachData($renderer->render($order, $this->locale ?? 'en'), 'tickets-'.$order->order_number.'.pdf', ['mime' => 'application/pdf']);
        }

        return $mail;
    }
}
