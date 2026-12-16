<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Authorization\Services\PermissionResolver;
use App\Domain\Events\Enums\EventStatus;
use App\Domain\Events\Models\Event;
use App\Domain\Events\Services\EventLifecycle;
use App\Domain\Events\Services\EventService;
use App\Domain\Organizations\Models\Membership;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Ticketing\Enums\TicketCategory;
use App\Domain\Ticketing\Enums\TicketTypeStatus;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Ticketing\Services\TicketTypeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Synthetic events and ticket types, built through the real domain
 * services (as the organization owner) so every invariant applies.
 * Requires BuildsTenants.
 */
trait BuildsCatalog
{
    protected function ownerContext(Organization $organization): TenantContext
    {
        $owner = Membership::query()->withoutGlobalScope('tenant')->where('organization_id', $organization->id)->orderBy('id')->firstOrFail();

        $context = new TenantContext(app(PermissionResolver::class));
        $context->forMember($organization, $owner->user()->firstOrFail(), $owner);

        return $context;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeEvent(Organization $organization, array $overrides = []): Event
    {
        return app(EventService::class)->create($this->ownerContext($organization), [
            'name' => 'Synthetic Festival',
            'starts_at' => Carbon::now()->addDays(30)->startOfHour(),
            'ends_at' => Carbon::now()->addDays(31)->startOfHour(),
            'timezone' => 'Europe/Brussels',
            ...$overrides,
        ], null, []);
    }

    /**
     * @param  array<string, mixed>  $overrides  ticket type fields; 'capacity' sets the inventory
     * @param  list<string>|null  $channels  null = all channels
     */
    protected function makeTicketType(Organization $organization, Event $event, array $overrides = [], ?array $channels = null): TicketType
    {
        static $sequence = 0;
        $sequence++;

        return app(TicketTypeService::class)->create($this->ownerContext($organization), $event, [
            'code' => 'TT'.$sequence,
            'name' => 'Regular '.$sequence,
            'category' => TicketCategory::Regular->value,
            'price_minor' => 2500,
            'capacity' => 100,
            'status' => TicketTypeStatus::Active->value,
            ...$overrides,
        ], $channels, [], []);
    }

    protected function publish(Organization $organization, Event $event): Event
    {
        return app(EventLifecycle::class)->transition($this->ownerContext($organization), $event, EventStatus::Published);
    }

    /**
     * A published event with one active ticket type of the given capacity.
     *
     * @param  array<string, mixed>  $ticketOverrides
     * @return array{0: Event, 1: TicketType}
     */
    protected function eventOnSale(Organization $organization, int $capacity = 100, array $ticketOverrides = []): array
    {
        $event = $this->makeEvent($organization);
        $ticketType = $this->makeTicketType($organization, $event, ['capacity' => $capacity, ...$ticketOverrides]);

        return [$this->publish($organization, $event), $ticketType];
    }

    /**
     * @param  array<string, int>  $items  ticket type public id => quantity
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function reservationPayload(Event $event, array $items, array $extra = []): array
    {
        return [
            'event_id' => $event->public_id,
            'items' => array_map(static fn (string $id, int $qty): array => ['ticket_type_id' => $id, 'quantity' => $qty], array_keys($items), array_values($items)),
            ...$extra,
        ];
    }

    /**
     * @return array{total: int, reserved: int, sold: int}
     */
    protected function stock(TicketType $ticketType): array
    {
        $row = DB::table('inventory')->where('ticket_type_id', $ticketType->id)->first();

        return ['total' => (int) $row->total_quantity, 'reserved' => (int) $row->reserved_quantity, 'sold' => (int) $row->sold_quantity];
    }
}
