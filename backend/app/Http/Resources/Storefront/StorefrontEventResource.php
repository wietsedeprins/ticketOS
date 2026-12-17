<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Domain\Events\Models\Event;
use App\Domain\Events\Models\EventLocalization;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * Public view of an event: no capacity, no internal status details, no IDs
 * other than public ones. Name and description in the request locale.
 *
 * @mixin Event
 */
final class StorefrontEventResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        /** @var EventLocalization|null $localized */
        $localized = $this->relationLoaded('localizations') ? $this->localizations->firstWhere('locale', app()->getLocale()) : null;

        return $this->envelope($this->public_id, 'storefront_event', [
            'slug' => $this->slug,
            'organization' => $this->relationLoaded('organization') ? [
                'slug' => $this->organization->slug,
                'name' => $this->organization->name,
            ] : null,
            'name' => $localized->name ?? $this->name,
            'description' => $localized->description ?? $this->description,
            'terms' => $localized?->terms_text,
            'status' => $this->status->value,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'doors_open_at' => $this->doors_open_at?->toIso8601String(),
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'max_tickets_per_order' => $this->maxTicketsPerOrder(),
            'venue' => $this->relationLoaded('venue') && $this->venue !== null ? [
                'name' => $this->venue->name,
                'city' => $this->venue->city,
                'country_code' => $this->venue->country_code,
            ] : null,
        ]);
    }
}
