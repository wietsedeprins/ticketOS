<?php

declare(strict_types=1);

namespace App\Domain\Storefront\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Storefront\Models\OrganizationBranding;
use App\Domain\Tenancy\TenantContext;

/** Webshop branding of the organization in the tenant context. */
final class BrandingService
{
    private const FIELDS = ['display_name', 'tagline', 'primary_color', 'accent_color', 'support_email'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function forOrganization(int $organizationId): ?OrganizationBranding
    {
        return OrganizationBranding::query()->withoutGlobalScope('tenant')->where('organization_id', $organizationId)->first();
    }

    /** @param array<string, string|null> $data validated input */
    public function update(TenantContext $context, array $data): OrganizationBranding
    {
        $branding = OrganizationBranding::query()->where('organization_id', $context->organizationId())->first() ?? new OrganizationBranding;
        $before = $branding->exists ? $branding->only(self::FIELDS) : null;

        $values = array_intersect_key($data, array_flip(self::FIELDS));
        foreach (['primary_color', 'accent_color'] as $color) {
            if (isset($values[$color])) {
                $values[$color] = strtolower($values[$color]);
            }
        }
        $branding->forceFill(['organization_id' => $context->organizationId(), ...$values])->save();

        $this->audit->record(AuditEntry::inTenant($context, 'branding.updated', 'organization_branding', (string) $branding->id, $before, $branding->only(self::FIELDS)));

        return $branding->refresh();
    }
}
