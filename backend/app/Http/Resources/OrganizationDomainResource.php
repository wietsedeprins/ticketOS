<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Storefront\Models\OrganizationDomain;
use Illuminate\Http\Request;

/** @mixin OrganizationDomain */
final class OrganizationDomainResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return $this->envelope($this->public_id, 'organization_domain', [
            'domain' => $this->domain,
            'status' => $this->status->value,
            // What the organizer must publish in DNS (docs/DNS_TLS.md).
            'dns' => [
                'cname' => ['name' => $this->domain, 'value' => config('ticketos.storefront.cname_target')],
                'txt' => ['name' => $this->verificationRecordName(), 'value' => $this->verificationRecordValue()],
            ],
            'verified_at' => $this->verified_at?->toIso8601String(),
            'last_checked_at' => $this->last_checked_at?->toIso8601String(),
            'last_check_result' => $this->last_check_result,
            'created_at' => $this->created_at?->toIso8601String(),
        ]);
    }
}
