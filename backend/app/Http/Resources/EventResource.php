<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Events\Models\Event;
use App\Domain\Events\Models\EventLocalization;
use Illuminate\Http\Request;

/**
 * Times are UTC (ISO 8601); `timezone` is the event's local zone for display.
 * Expects `venue` and `localizations` to be eager-loaded.
 *
 * @mixin Event
 */
final class EventResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'event', [
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'status' => $this->status->value,
            'visibility' => $this->visibility->value,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'doors_open_at' => $this->doors_open_at?->toIso8601String(),
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'capacity' => $this->capacity,
            'max_tickets_per_order' => $this->maxTicketsPerOrder(),
            'sales_starts_at' => $this->sales_starts_at?->toIso8601String(),
            'sales_ends_at' => $this->sales_ends_at?->toIso8601String(),
            'publish_at' => $this->publish_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'terms_version' => $this->terms_version,
            'venue' => $this->relationLoaded('venue') && $this->venue !== null
                ? ['id' => $this->venue->public_id, 'name' => $this->venue->name]
                : null,
            'translations' => $this->relationLoaded('localizations')
                ? $this->localizations->mapWithKeys(static fn (EventLocalization $l): array => [$l->locale => [
                    'name' => $l->name,
                    'description' => $l->description,
                    'terms_text' => $l->terms_text,
                ]])->all()
                : new \stdClass,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ]);
    }
}
