<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Ticketing\Models\TicketPriceRule;
use Illuminate\Http\Request;

/** @mixin TicketPriceRule */
final class PriceRuleResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'price_rule', [
            'name' => $this->name,
            'price_minor' => $this->price_minor,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'priority' => $this->priority,
            'status' => $this->status->value,
        ]);
    }
}
