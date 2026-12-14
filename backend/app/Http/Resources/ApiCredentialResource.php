<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\ApiCredentials\Models\ApiCredential;
use Illuminate\Http\Request;

/**
 * Never contains the secret or its hash. The full key is only added once by
 * the controller on creation/rotation.
 *
 * @mixin ApiCredential
 */
final class ApiCredentialResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'api_credential', [
            'name' => $this->name,
            'key_prefix' => $this->key_prefix,
            'scopes' => $this->scopes(),
            'status' => $this->status(),
            'rate_limit_per_minute' => $this->rate_limit_per_minute,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ]);
    }
}
