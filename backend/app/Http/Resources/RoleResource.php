<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Authorization\Models\Role;
use Illuminate\Http\Request;

/** @mixin Role */
final class RoleResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'role', [
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'scope_type' => $this->scope_type,
            'is_system' => $this->is_system,
            'is_custom' => $this->organization_id !== null,
            'permissions' => $this->whenLoaded('permissions', fn () => $this->permissions->pluck('key')->sort()->values()->all()),
        ]);
    }
}
