<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Payments\Models\Payment;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Services\TicketTokens;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * The buyer's view of an order, for whoever holds its access token. Amounts
 * are the server snapshot. QR tokens are shown only for active tickets
 * (controlled issuance, CLAUDE.md §8); the e-mail address is not echoed.
 * Expects event, items, payments and tickets.ticketType loaded.
 *
 * @mixin Order
 */
final class StorefrontOrderResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        $tokens = app(TicketTokens::class);
        /** @var Payment|null $payment */
        $payment = $this->payments->sortByDesc('attempt')->first();
        $hasTickets = $this->tickets->contains('status', TicketStatus::Active);

        return $this->envelope($this->public_id, 'order', [
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'currency' => $this->currency,
            'subtotal_minor' => $this->subtotal_minor,
            'discount_minor' => $this->discount_minor,
            'service_fee_minor' => $this->service_fee_minor,
            'tax_minor' => $this->tax_minor,
            'total_minor' => $this->total_minor,
            'refunded_minor' => $this->refunded_minor,
            'is_free' => $this->is_free,
            'locale' => $this->locale,
            'expires_at' => $this->expires_at->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'buyer' => [
                'first_name' => $this->buyer_snapshot_json['first_name'] ?? null,
                'last_name' => $this->buyer_snapshot_json['last_name'] ?? null,
            ],
            'event' => [
                'id' => $this->event->public_id,
                'slug' => $this->event->slug,
                'name' => $this->event->name,
                'starts_at' => $this->event->starts_at->toIso8601String(),
                'timezone' => $this->event->timezone,
            ],
            'items' => $this->items->sortBy('id')->map(static fn (OrderItem $item): array => [
                'description' => $item->description_snapshot,
                'quantity' => $item->quantity,
                'unit_price_minor' => $item->unit_price_minor,
                'discount_minor' => $item->discount_minor,
                'service_fee_minor' => $item->service_fee_minor,
                'tax_minor' => $item->tax_minor,
                'line_total_minor' => $item->line_total_minor,
            ])->values()->all(),
            'payment' => $payment === null ? null : [
                'id' => $payment->public_id,
                'status' => $payment->status->value,
                'checkout_url' => $payment->status->isInProgress() ? $payment->checkout_url : null,
                'attempt' => $payment->attempt,
            ],
            'tickets' => $this->tickets->sortBy('id')->map(static fn (Ticket $ticket): array => [
                'id' => $ticket->public_id,
                'ticket_number' => $ticket->ticket_number,
                'ticket_type' => $ticket->ticketType->name,
                'status' => $ticket->status->value,
                'qr_token' => $ticket->status === TicketStatus::Active ? $tokens->token($ticket) : null,
            ])->values()->all(),
            'tickets_pdf_url' => $hasTickets
                ? URL::temporarySignedRoute('api.v1.storefront.orders.tickets-pdf', now()->addMinutes(30), ['order' => $this->public_id])
                : null,
        ]);
    }
}
