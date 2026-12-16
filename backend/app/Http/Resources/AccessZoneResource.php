<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Events\Models\AccessZone;
use Illuminate\Http\Request;

/** @mixin AccessZone */
final class AccessZoneResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'access_zone', [
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'capacity' => $this->capacity,
            'is_default' => $this->is_default,
            'status' => $this->status->value,
        ]);
    }
}
