<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Events\Models\Event;
use App\Domain\Ticketing\Enums\ActiveStatus;
use App\Domain\Ticketing\Enums\TicketTypeStatus;
use App\Domain\Ticketing\Models\TicketPriceRule;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Ticketing\Services\PriceCalculator;
use Illuminate\Support\Carbon;

/**
 * Read model of what can be sold right now. Not a reservation: numbers can
 * change the next moment; only ReservationService holds stock.
 */
final class AvailabilityService
{
    public function __construct(private readonly PriceCalculator $prices) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function forEvent(Event $event): array
    {
        $now = Carbon::now();
        $ticketTypes = TicketType::query()
            ->where('event_id', $event->id)
            ->where('status', '!=', TicketTypeStatus::Archived)
            ->with('inventory')
            ->orderBy('sort_order')->orderBy('id')
            ->get();
        $rules = TicketPriceRule::query()->whereIn('ticket_type_id', $ticketTypes->pluck('id'))->where('status', ActiveStatus::Active)->get();

        return $ticketTypes->map(function (TicketType $ticketType) use ($event, $rules, $now): array {
            $inventory = $ticketType->inventory;
            $price = $this->prices->unitPrice($ticketType, $rules, $now);
            $available = $inventory?->available() ?? 0;

            return [
                'ticket_type_id' => $ticketType->public_id,
                'code' => $ticketType->code,
                'name' => $ticketType->name,
                'status' => $ticketType->status->value,
                'total_quantity' => $inventory?->total_quantity ?? 0,
                'reserved_quantity' => $inventory?->reserved_quantity ?? 0,
                'sold_quantity' => $inventory?->sold_quantity ?? 0,
                'available_quantity' => $available,
                'current_price_minor' => $price['price_minor'],
                'currency' => $ticketType->currency,
                'on_sale' => $event->status->acceptsReservations() && $event->salesWindowOpen($now)
                    && $ticketType->status === TicketTypeStatus::Active && $ticketType->salesWindowOpen($now) && $available > 0,
            ];
        })->values()->all();
    }
}
