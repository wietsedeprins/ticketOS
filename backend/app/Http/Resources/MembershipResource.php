<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Organizations\Models\Membership;
use Illuminate\Http\Request;

/** @mixin Membership */
final class MembershipResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'membership', [
            'kind' => $this->kind->value,
            'status' => $this->status->value,
            'joined_at' => $this->joined_at?->toIso8601String(),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->public_id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'mfa_enabled' => $this->user->mfa_enabled,
            ]),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->map(static fn ($role) => [
                'id' => $role->public_id,
                'key' => $role->key,
                'name' => $role->name,
                'event_id' => $role->pivot->event_id,
            ])->values()->all()),
        ]);
    }
}
