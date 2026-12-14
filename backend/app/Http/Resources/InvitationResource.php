<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Organizations\Models\Invitation;
use Illuminate\Http\Request;

/** @mixin Invitation */
final class InvitationResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'invitation', [
            'email' => $this->email,
            'kind' => $this->kind->value,
            'status' => $this->displayStatus(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->map(static fn ($r) => ['id' => $r->public_id, 'key' => $r->key, 'name' => $r->name])->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ]);
    }
}
