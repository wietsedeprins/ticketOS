<?php

declare(strict_types=1);

namespace App\Domain\Events\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Events\Enums\RecordStatus;
use App\Domain\Events\Models\AccessZone;
use App\Domain\Events\Models\Event;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;

final class AccessZoneService
{
    public const EDITABLE = ['name', 'description', 'capacity', 'is_default', 'status'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function create(TenantContext $context, Event $event, array $data): AccessZone
    {
        return DB::transaction(function () use ($context, $event, $data): AccessZone {
            if (AccessZone::query()->where('event_id', $event->id)->where('code', $data['code'])->exists()) {
                throw new ApiException('access_zone_code_taken', __('events.zone_code_taken'), 409);
            }

            $zone = new AccessZone;
            $zone->forceFill([
                ...array_intersect_key($data, array_flip(self::EDITABLE)),
                'code' => $data['code'],
                'organization_id' => $event->organization_id,
                'event_id' => $event->id,
                'status' => RecordStatus::Active,
            ])->save();

            $this->keepSingleDefault($zone);
            $this->audit->record(AuditEntry::inTenant($context, 'access_zone.created', 'access_zone', $zone->public_id, after: $zone->only(['code', ...self::EDITABLE])));

            return $zone->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function update(TenantContext $context, AccessZone $zone, array $data): AccessZone
    {
        return DB::transaction(function () use ($context, $zone, $data): AccessZone {
            $before = $zone->only(self::EDITABLE);
            $zone->forceFill(array_intersect_key($data, array_flip(self::EDITABLE)))->save();

            $this->keepSingleDefault($zone);
            $this->audit->record(AuditEntry::inTenant($context, 'access_zone.updated', 'access_zone', $zone->public_id, $before, $zone->only(self::EDITABLE)));

            return $zone->refresh();
        });
    }

    private function keepSingleDefault(AccessZone $zone): void
    {
        if ($zone->is_default) {
            AccessZone::query()->where('event_id', $zone->event_id)->whereKeyNot($zone->id)->update(['is_default' => false]);
        }
    }
}
