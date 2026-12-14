<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\SupportAccess\Models\SupportSession;
use Illuminate\Http\Request;

/** @mixin SupportSession */
final class SupportSessionResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'support_session', [
            'organization' => $this->whenLoaded('organization', fn () => [
                'id' => $this->organization->public_id,
                'name' => $this->organization->name,
            ]),
            'reason' => $this->reason,
            'access_level' => $this->access_level->value,
            'status' => $this->isActive() ? 'active' : ($this->status->value === 'active' ? 'expired' : $this->status->value),
            'started_at' => $this->started_at->toIso8601String(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
        ]);
    }
}
