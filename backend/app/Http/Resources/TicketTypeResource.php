<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Events\Models\AccessZone;
use App\Domain\Ticketing\Models\SalesChannel;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Ticketing\Models\TicketTypeLocalization;
use Illuminate\Http\Request;

/**
 * Organizer view of a ticket type. The access code is never returned (only
 * its hash is stored); `has_access_code` tells whether one is set.
 * Expects inventory, accessZones, salesChannels and localizations loaded.
 *
 * @mixin TicketType
 */
final class TicketTypeResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        $inventory = $this->relationLoaded('inventory') ? $this->inventory : null;

        return $this->envelope($this->public_id, 'ticket_type', [
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'category' => $this->category->value,
            'price_minor' => $this->price_minor,
            'currency' => $this->currency,
            'min_per_order' => $this->min_per_order,
            'max_per_order' => $this->max_per_order,
            'admits' => $this->admits,
            'sales_starts_at' => $this->sales_starts_at?->toIso8601String(),
            'sales_ends_at' => $this->sales_ends_at?->toIso8601String(),
            'valid_from' => $this->valid_from?->toIso8601String(),
            'valid_until' => $this->valid_until?->toIso8601String(),
            'status' => $this->status->value,
            'visibility' => $this->visibility->value,
            'has_access_code' => $this->access_code_hash !== null,
            'transfer_allowed' => $this->transfer_allowed,
            'personalization_required' => $this->personalization_required,
            'sort_order' => $this->sort_order,
            'inventory' => $inventory === null ? null : [
                'total' => $inventory->total_quantity,
                'reserved' => $inventory->reserved_quantity,
                'sold' => $inventory->sold_quantity,
                'available' => $inventory->available(),
            ],
            'access_zone_ids' => $this->relationLoaded('accessZones')
                ? $this->accessZones->map(static fn (AccessZone $z): string => $z->public_id)->values()->all()
                : [],
            'sales_channels' => $this->relationLoaded('salesChannels')
                ? $this->salesChannels->map(static fn (SalesChannel $c): string => $c->key)->values()->all()
                : [],
            'translations' => $this->relationLoaded('localizations')
                ? $this->localizations->mapWithKeys(static fn (TicketTypeLocalization $l): array => [$l->locale => [
                    'name' => $l->name,
                    'description' => $l->description,
                ]])->all()
                : new \stdClass,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ]);
    }
}
