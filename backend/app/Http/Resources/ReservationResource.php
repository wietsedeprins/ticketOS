<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Inventory\Models\Reservation;
use App\Domain\Inventory\Models\ReservationItem;
use Illuminate\Http\Request;

/**
 * All amounts are server-computed integer minor units. Expects event,
 * salesChannel, promotion and items.ticketType loaded.
 *
 * @mixin Reservation
 */
final class ReservationResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'reservation', [
            'status' => $this->status->value,
            'event_id' => $this->event->public_id,
            'sales_channel' => $this->salesChannel->key,
            'promotion_code' => $this->promotion?->code,
            'currency' => $this->currency,
            'subtotal_minor' => $this->subtotal_minor,
            'discount_minor' => $this->discount_minor,
            'total_minor' => $this->total_minor,
            'expires_at' => $this->expires_at->toIso8601String(),
            'items' => $this->items->map(static fn (ReservationItem $item): array => [
                'ticket_type_id' => $item->ticketType->public_id,
                'description' => $item->description_snapshot,
                'quantity' => $item->quantity,
                'unit_price_minor' => $item->unit_price_minor,
                'discount_minor' => $item->discount_minor,
                'line_total_minor' => $item->line_total_minor,
            ])->values()->all(),
            'released_at' => $this->released_at?->toIso8601String(),
            'expired_at' => $this->expired_at?->toIso8601String(),
            'converted_at' => $this->converted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ]);
    }
}
