<?php

declare(strict_types=1);

namespace App\Domain\Events\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Events\Enums\RecordStatus;
use App\Domain\Events\Models\Venue;
use App\Domain\Tenancy\TenantContext;

final class VenueService
{
    public const EDITABLE = ['name', 'address_line1', 'address_line2', 'postal_code', 'city', 'country_code', 'timezone', 'capacity', 'status'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function create(TenantContext $context, array $data): Venue
    {
        $venue = new Venue;
        $venue->forceFill([
            ...array_intersect_key($data, array_flip(self::EDITABLE)),
            'organization_id' => $context->organizationId(),
            'status' => RecordStatus::Active,
        ])->save();

        $this->audit->record(AuditEntry::inTenant($context, 'venue.created', 'venue', $venue->public_id, after: $venue->only(self::EDITABLE)));

        return $venue->refresh();
    }

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function update(TenantContext $context, Venue $venue, array $data): Venue
    {
        $before = $venue->only(self::EDITABLE);
        $venue->forceFill(array_intersect_key($data, array_flip(self::EDITABLE)))->save();

        $this->audit->record(AuditEntry::inTenant($context, 'venue.updated', 'venue', $venue->public_id, $before, $venue->only(self::EDITABLE)));

        return $venue->refresh();
    }
}
