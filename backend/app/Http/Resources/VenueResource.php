<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Events\Models\Venue;
use Illuminate\Http\Request;

/** @mixin Venue */
final class VenueResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'venue', [
            'name' => $this->name,
            'address_line1' => $this->address_line1,
            'address_line2' => $this->address_line2,
            'postal_code' => $this->postal_code,
            'city' => $this->city,
            'country_code' => $this->country_code,
            'timezone' => $this->timezone,
            'capacity' => $this->capacity,
            'status' => $this->status->value,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ]);
    }
}
