<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Events\Models\AccessZone;
use App\Domain\Events\Models\Event;
use App\Domain\Inventory\Models\Inventory;
use App\Domain\Inventory\Services\InventoryErrors;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Ticketing\Enums\TicketCategory;
use App\Domain\Ticketing\Enums\TicketTypeStatus;
use App\Domain\Ticketing\Enums\TicketVisibility;
use App\Domain\Ticketing\Models\SalesChannel;
use App\Domain\Ticketing\Models\TicketPriceRule;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Ticketing\Models\TicketTypeLocalization;
use App\Exceptions\ApiException;
use App\Support\Database\RowLockingTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ticket types and their inventory. A ticket type and its inventory row are
 * created together; capacity changes go through a conditional update that
 * never drops below what is reserved + sold.
 *
 * Lock order: event (FOR UPDATE) before inventory, as in the reservation
 * engine, so capacity changes serialize with event-level checks.
 */
final class TicketTypeService
{
    public const EDITABLE = [
        'name', 'description', 'category', 'price_minor', 'min_per_order', 'max_per_order', 'admits', 'sales_starts_at',
        'sales_ends_at', 'valid_from', 'valid_until', 'status', 'visibility', 'transfer_allowed', 'personalization_required', 'sort_order',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RowLockingTransaction $transactions,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     * @param  list<string>|null  $channelKeys  null = every channel of the organization
     * @param  list<string>  $zoneIds  public IDs of access zones of this event
     * @param  array<string, array{name: string, description?: string|null}>  $translations
     */
    public function create(TenantContext $context, Event $event, array $data, ?array $channelKeys, array $zoneIds, array $translations): TicketType
    {
        return $this->transactions->run(function () use ($context, $event, $data, $channelKeys, $zoneIds, $translations): TicketType {
            $lockedEvent = $this->lockEvent($event);

            if (TicketType::query()->where('event_id', $lockedEvent->id)->where('code', $data['code'])->exists()) {
                throw new ApiException('ticket_type_code_taken', __('events.ticket_type_code_taken'), 409);
            }

            $ticketType = new TicketType;
            $ticketType->forceFill([
                // Explicit defaults: a new model does not know the column defaults.
                'min_per_order' => 1,
                'max_per_order' => (int) config('ticketos.inventory.default_max_tickets_per_order'),
                'admits' => 1,
                'sort_order' => 0,
                'transfer_allowed' => true,
                'personalization_required' => false,
                ...array_intersect_key($data, array_flip(self::EDITABLE)),
                'organization_id' => $lockedEvent->organization_id,
                'event_id' => $lockedEvent->id,
                'code' => $data['code'],
                'currency' => $lockedEvent->currency,
                'status' => $data['status'] ?? TicketTypeStatus::Draft,
                'visibility' => $data['visibility'] ?? TicketVisibility::Public,
                'access_code_hash' => isset($data['access_code']) ? TicketType::hashAccessCode((string) $data['access_code']) : null,
            ]);
            $zones = $this->zones($lockedEvent, $zoneIds);
            $this->assertCategoryRules($ticketType, count($zones));
            $ticketType->save();

            $this->assertEventCapacity($lockedEvent, (int) $data['capacity'] * $ticketType->admits, $ticketType->id);

            $inventory = new Inventory;
            $inventory->forceFill([
                'organization_id' => $lockedEvent->organization_id,
                'ticket_type_id' => $ticketType->id,
                'total_quantity' => (int) $data['capacity'],
            ])->save();

            $ticketType->accessZones()->sync($zones);
            $ticketType->salesChannels()->sync($this->channels($lockedEvent, $channelKeys));
            $this->syncTranslations($ticketType, $translations);

            $this->audit->record(AuditEntry::inTenant($context, 'ticket_type.created', 'ticket_type', $ticketType->public_id, after: $this->snapshot($ticketType->refresh(), $inventory)));

            return $ticketType;
        });
    }

    /**
     * @param  array<string, mixed>  $data  validated input
     * @param  list<string>|null  $channelKeys  null = unchanged
     * @param  list<string>|null  $zoneIds  null = unchanged
     * @param  array<string, array{name: string, description?: string|null}>|null  $translations  null = unchanged
     */
    public function update(TenantContext $context, TicketType $ticketType, array $data, ?array $channelKeys, ?array $zoneIds, ?array $translations): TicketType
    {
        return $this->transactions->run(function () use ($context, $ticketType, $data, $channelKeys, $zoneIds, $translations): TicketType {
            $event = $this->lockEvent($ticketType->event()->firstOrFail());
            /** @var TicketType $locked */
            $locked = TicketType::query()->whereKey($ticketType->id)->lockForUpdate()->firstOrFail();
            /** @var Inventory $inventory */
            $inventory = Inventory::query()->where('ticket_type_id', $locked->id)->lockForUpdate()->firstOrFail();
            $before = $this->snapshot($locked, $inventory);

            if ($locked->status === TicketTypeStatus::Archived) {
                throw new ApiException('ticket_type_archived', __('events.ticket_type_archived'), 409);
            }

            $locked->forceFill(array_intersect_key($data, array_flip(self::EDITABLE)));
            if (array_key_exists('access_code', $data)) {
                $locked->access_code_hash = $data['access_code'] === null ? null : TicketType::hashAccessCode((string) $data['access_code']);
            }

            $zones = $zoneIds === null ? $locked->accessZones()->pluck('access_zones.id')->all() : $this->zones($event, $zoneIds);
            $this->assertCategoryRules($locked, count($zones));

            if (TicketPriceRule::query()->where('ticket_type_id', $locked->id)->exists() && $locked->category === TicketCategory::FreeRegistration) {
                throw ValidationException::withMessages(['category' => [__('events.free_without_price_rules')]]);
            }
            $locked->save();

            if (array_key_exists('capacity', $data)) {
                $this->changeCapacity($event, $locked, $inventory, (int) $data['capacity']);
            } elseif (array_key_exists('admits', $data)) {
                $this->assertEventCapacity($event, $inventory->total_quantity * $locked->admits, $locked->id);
            }

            if ($zoneIds !== null) {
                $locked->accessZones()->sync($zones);
            }
            if ($channelKeys !== null) {
                $locked->salesChannels()->sync($this->channels($event, $channelKeys));
            }
            if ($translations !== null) {
                $this->syncTranslations($locked, $translations);
            }

            $after = $this->snapshot($locked->refresh(), $inventory->refresh());
            $this->audit->record(AuditEntry::inTenant($context, 'ticket_type.updated', 'ticket_type', $locked->public_id, $before, $after));

            return $locked;
        });
    }

    private function changeCapacity(Event $event, TicketType $ticketType, Inventory $inventory, int $capacity): void
    {
        $this->assertEventCapacity($event, $capacity * $ticketType->admits, $ticketType->id);

        // Conditional update: never below reserved + sold (also a CHECK constraint).
        $updated = DB::table('inventory')
            ->where('id', $inventory->id)
            ->whereRaw('reserved_quantity + sold_quantity <= ?', [$capacity])
            ->update(['total_quantity' => $capacity, 'version' => DB::raw('version + 1'), 'updated_at' => Carbon::now()]);

        if ($updated !== 1) {
            throw InventoryErrors::capacityBelowAllocated($inventory->reserved_quantity + $inventory->sold_quantity);
        }
    }

    /** The sum of admissions of all ticket types may not exceed an event capacity. */
    private function assertEventCapacity(Event $event, int $admissionsOfThisType, int $ticketTypeId): void
    {
        if ($event->capacity === null) {
            return;
        }

        $others = (int) DB::table('ticket_types')
            ->join('inventory', 'inventory.ticket_type_id', '=', 'ticket_types.id')
            ->where('ticket_types.event_id', $event->id)
            ->where('ticket_types.id', '!=', $ticketTypeId)
            ->where('ticket_types.status', '!=', TicketTypeStatus::Archived->value)
            ->sum(DB::raw('inventory.total_quantity * ticket_types.admits'));

        if ($others + $admissionsOfThisType > $event->capacity) {
            throw InventoryErrors::eventCapacityExceeded($event->capacity);
        }
    }

    /**
     * Business rules per category (PRD §4.3). Field-level validation is done
     * by the FormRequest; these rules combine fields.
     */
    private function assertCategoryRules(TicketType $ticketType, int $zoneCount): void
    {
        $errors = [];
        $category = $ticketType->category;

        if ($category === TicketCategory::FreeRegistration && $ticketType->price_minor !== 0) {
            $errors['price_minor'][] = __('events.free_must_be_zero');
        }
        if ($category !== TicketCategory::FreeRegistration && $ticketType->price_minor === 0) {
            $errors['price_minor'][] = __('events.zero_price_requires_free');
        }
        if ($category === TicketCategory::Group && $ticketType->admits < 2) {
            $errors['admits'][] = __('events.group_admits');
        }
        if ($category === TicketCategory::Combi && $zoneCount < 2) {
            $errors['access_zone_ids'][] = __('events.combi_zones');
        }
        if ($category->requiresValidityWindow() && ($ticketType->valid_from === null || $ticketType->valid_until === null)) {
            $errors['valid_from'][] = __('events.validity_required');
        }
        if ($ticketType->valid_from !== null && $ticketType->valid_until !== null && $ticketType->valid_until->lte($ticketType->valid_from)) {
            $errors['valid_until'][] = __('events.validity_order');
        }
        if ($category->requiresAccessCode() && $ticketType->access_code_hash === null) {
            $errors['access_code'][] = __('events.access_code_required');
        }
        if ($ticketType->max_per_order < $ticketType->min_per_order) {
            $errors['max_per_order'][] = __('events.max_below_min');
        }
        if ($ticketType->sales_starts_at !== null && $ticketType->sales_ends_at !== null && $ticketType->sales_ends_at->lte($ticketType->sales_starts_at)) {
            $errors['sales_ends_at'][] = __('events.window_order');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function lockEvent(Event $event): Event
    {
        /** @var Event $locked */
        $locked = Event::query()->withoutGlobalScope('tenant')->whereKey($event->id)->lockForUpdate()->firstOrFail();

        if ($locked->status->isFinal()) {
            throw new ApiException('event_not_editable', __('events.not_editable'), 409, ['status' => $locked->status->value]);
        }

        return $locked;
    }

    /**
     * @param  list<string>  $publicIds
     * @return list<int>
     */
    private function zones(Event $event, array $publicIds): array
    {
        $ids = AccessZone::query()->withoutGlobalScope('tenant')->where('event_id', $event->id)->whereIn('public_id', $publicIds)->pluck('id')->all();

        if (count($ids) !== count(array_unique($publicIds))) {
            throw ValidationException::withMessages(['access_zone_ids' => [__('events.unknown_zone')]]);
        }

        return array_map('intval', $ids);
    }

    /**
     * @param  list<string>|null  $keys
     * @return list<int>
     */
    private function channels(Event $event, ?array $keys): array
    {
        $query = SalesChannel::query()->withoutGlobalScope('tenant')->where('organization_id', $event->organization_id);
        if ($keys === null) {
            return array_map('intval', $query->pluck('id')->all());
        }

        $ids = $query->whereIn('key', $keys)->pluck('id')->all();
        if (count($ids) !== count(array_unique($keys))) {
            throw ValidationException::withMessages(['sales_channels' => [__('events.unknown_channel')]]);
        }

        return array_map('intval', $ids);
    }

    /**
     * @param  array<string, array{name: string, description?: string|null}>  $translations
     */
    private function syncTranslations(TicketType $ticketType, array $translations): void
    {
        foreach ($translations as $locale => $translation) {
            $localization = TicketTypeLocalization::query()->where('ticket_type_id', $ticketType->id)->where('locale', $locale)->first() ?? new TicketTypeLocalization;
            $localization->forceFill([
                'ticket_type_id' => $ticketType->id,
                'locale' => $locale,
                'name' => $translation['name'],
                'description' => $translation['description'] ?? null,
            ])->save();
        }

        TicketTypeLocalization::query()->where('ticket_type_id', $ticketType->id)->whereNotIn('locale', array_keys($translations))->delete();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(TicketType $ticketType, Inventory $inventory): array
    {
        return [
            'code' => $ticketType->code,
            'name' => $ticketType->name,
            'category' => $ticketType->category->value,
            'status' => $ticketType->status->value,
            'visibility' => $ticketType->visibility->value,
            'price_minor' => $ticketType->price_minor,
            'currency' => $ticketType->currency,
            'capacity' => $inventory->total_quantity,
            'min_per_order' => $ticketType->min_per_order,
            'max_per_order' => $ticketType->max_per_order,
            'admits' => $ticketType->admits,
            'sales_starts_at' => $ticketType->sales_starts_at?->toIso8601String(),
            'sales_ends_at' => $ticketType->sales_ends_at?->toIso8601String(),
            'access_code' => $ticketType->access_code_hash === null ? null : 'set',
        ];
    }
}
