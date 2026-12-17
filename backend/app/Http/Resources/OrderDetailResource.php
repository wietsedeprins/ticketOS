<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Http\Request;

/**
 * Expects items, payments, refunds.tickets, tickets.ticketType and history
 * loaded in addition to OrderResource's relations. QR tokens are never
 * part of the organizer view.
 */
final class OrderDetailResource extends OrderResource
{
    public function toArray(Request $request): array
    {
        $ticketIds = $this->tickets->pluck('public_id', 'id');

        return $this->envelope($this->public_id, 'order', [
            ...$this->summary(),
            'items' => $this->items->sortBy('id')->map(static fn (OrderItem $item): array => [
                'description' => $item->description_snapshot,
                'category' => $item->category_snapshot,
                'quantity' => $item->quantity,
                'unit_price_minor' => $item->unit_price_minor,
                'discount_minor' => $item->discount_minor,
                'service_fee_minor' => $item->service_fee_minor,
                'tax_rate_bp' => $item->tax_rate_bp,
                'service_fee_tax_rate_bp' => $item->service_fee_tax_rate_bp,
                'tax_minor' => $item->tax_minor,
                'line_total_minor' => $item->line_total_minor,
            ])->values()->all(),
            'payments' => $this->payments->sortBy('attempt')->map(static fn (Payment $p): array => [
                'id' => $p->public_id,
                'attempt' => $p->attempt,
                'provider' => $p->provider,
                'settlement_model' => $p->settlement_model->value,
                'status' => $p->status->value,
                'amount_minor' => $p->amount_minor,
                'refunded_minor' => $p->refunded_minor,
                'failure_code' => $p->failure_code,
                'paid_at' => $p->paid_at?->toIso8601String(),
                'created_at' => $p->created_at?->toIso8601String(),
            ])->values()->all(),
            'refunds' => $this->refunds->sortBy('id')->map(static fn (Refund $r): array => [
                'id' => $r->public_id,
                'kind' => $r->kind,
                'status' => $r->status->value,
                'amount_minor' => $r->amount_minor,
                'reason' => $r->reason,
                'failure_code' => $r->failure_code,
                'ticket_ids' => $r->tickets->pluck('public_id')->values()->all(),
                'completed_at' => $r->completed_at?->toIso8601String(),
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values()->all(),
            'tickets' => $this->tickets->sortBy('id')->map(static fn (Ticket $t): array => [
                'id' => $t->public_id,
                'ticket_number' => $t->ticket_number,
                'ticket_type' => $t->ticketType->name,
                'status' => $t->status->value,
                'issued_at' => $t->issued_at->toIso8601String(),
                'refunded_at' => $t->refunded_at?->toIso8601String(),
            ])->values()->all(),
            'history' => $this->history->sortBy('id')->map(static fn (OrderStatusHistory $h): array => [
                'from' => $h->from_status,
                'to' => $h->to_status,
                'reason' => $h->reason,
                'actor_type' => $h->actor_type,
                'at' => $h->created_at?->toIso8601String(),
            ])->values()->all(),
        ]);
    }
}
