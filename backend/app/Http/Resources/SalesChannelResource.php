<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Ticketing\Models\SalesChannel;
use Illuminate\Http\Request;

/** @mixin SalesChannel */
final class SalesChannelResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'sales_channel', [
            'key' => $this->key,
            'name' => $this->name,
            'channel_type' => $this->channel_type->value,
            'status' => $this->status->value,
        ]);
    }
}
