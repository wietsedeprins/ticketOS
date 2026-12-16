<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Marketing\Models\Promotion;
use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Http\Request;

/** @mixin Promotion — expects `event` and `ticketTypes` loaded. */
final class PromotionResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'promotion', [
            'code' => $this->code,
            'name' => $this->name,
            'discount_type' => $this->discount_type->value,
            'discount_value' => $this->discount_value,
            'currency' => $this->currency,
            'event_id' => $this->relationLoaded('event') ? $this->event?->public_id : null,
            'ticket_type_ids' => $this->relationLoaded('ticketTypes')
                ? $this->ticketTypes->map(static fn (TicketType $t): string => $t->public_id)->values()->all()
                : [],
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'usage_limit' => $this->usage_limit,
            'usage_count' => $this->usage_count,
            'status' => $this->status->value,
            'created_at' => $this->created_at?->toIso8601String(),
        ]);
    }
}
