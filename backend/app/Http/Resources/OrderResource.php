<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Orders\Models\Order;
use Illuminate\Http\Request;

/**
 * Organizer view of an order (list form). The detail adds items, payments,
 * refunds, tickets and history (OrderDetailResource).
 * Expects event, customer and salesChannel loaded.
 *
 * @mixin Order
 */
class OrderResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'order', $this->summary());
    }

    /** @return array<string, mixed> */
    protected function summary(): array
    {
        return [
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'event_id' => $this->event->public_id,
            'event_name' => $this->event->name,
            'sales_channel' => $this->salesChannel->key,
            'customer' => [
                'id' => $this->customer->public_id,
                'email' => $this->customer->email,
                'first_name' => $this->customer->first_name,
                'last_name' => $this->customer->last_name,
            ],
            'currency' => $this->currency,
            'subtotal_minor' => $this->subtotal_minor,
            'discount_minor' => $this->discount_minor,
            'service_fee_minor' => $this->service_fee_minor,
            'tax_minor' => $this->tax_minor,
            'total_minor' => $this->total_minor,
            'refunded_minor' => $this->refunded_minor,
            'is_free' => $this->is_free,
            'expires_at' => $this->expires_at->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
