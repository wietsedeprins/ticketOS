<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Organizations\Models\Organization;
use Illuminate\Http\Request;

/** @mixin Organization */
final class OrganizationResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'organization', [
            'name' => $this->name,
            'slug' => $this->slug,
            'legal_name' => $this->legal_name,
            'vat_number' => $this->vat_number,
            'company_number' => $this->company_number,
            'billing_email' => $this->billing_email,
            'country_code' => $this->country_code,
            'default_locale' => $this->default_locale,
            'timezone' => $this->timezone,
            'status' => $this->status->value,
            'security' => ['require_mfa' => $this->requiresMfa()],
            'created_at' => $this->created_at?->toIso8601String(),
        ]);
    }
}
