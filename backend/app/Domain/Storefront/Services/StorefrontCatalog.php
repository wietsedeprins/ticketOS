<?php

declare(strict_types=1);

namespace App\Domain\Storefront\Services;

use App\Domain\Events\Enums\EventStatus;
use App\Domain\Events\Enums\EventVisibility;
use App\Domain\Events\Models\Event;
use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Ticketing\Enums\ActiveStatus;
use App\Domain\Ticketing\Enums\SalesChannelType;
use App\Domain\Ticketing\Enums\TicketTypeStatus;
use App\Domain\Ticketing\Enums\TicketVisibility;
use App\Domain\Ticketing\Models\SalesChannel;
use App\Domain\Ticketing\Models\TicketPriceRule;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Ticketing\Services\PriceCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read side of the public storefronts. There is no tenant context here, so
 * every query filters on organization explicitly, and only what a buyer may
 * see leaves this class: public/unlisted events of active organizations,
 * public ticket types of the channel, server prices and an availability
 * bucket instead of stock counts.
 */
final class StorefrontCatalog
{
    /** Event statuses a buyer can open. */
    private const VISIBLE_STATUSES = [EventStatus::Published, EventStatus::SalesPaused, EventStatus::SoldOut];

    public function __construct(private readonly PriceCalculator $prices) {}

    public function activeOrganization(string $slug): ?Organization
    {
        return Organization::query()->where('slug', $slug)->where('status', OrganizationStatus::Active)->first();
    }

    /**
     * Listed events of all organizations selling through the marketplace.
     *
     * @return Builder<Event>
     */
    public function marketplaceEvents(): Builder
    {
        return $this->listed(SalesChannelType::Marketplace);
    }

    /** @return Builder<Event> */
    public function organizationEvents(Organization $organization): Builder
    {
        return $this->listed(SalesChannelType::OrganizerStore)->where('events.organization_id', $organization->id);
    }

    /** Public or unlisted (link-only) event of an organization; null when a buyer may not see it. */
    public function event(Organization $organization, string $slug): ?Event
    {
        return Event::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $organization->id)
            ->where('slug', $slug)
            ->whereIn('status', self::VISIBLE_STATUSES)
            ->whereIn('visibility', [EventVisibility::Public, EventVisibility::Unlisted])
            ->with(['venue' => static fn ($q) => $q->withoutGlobalScope('tenant'), 'localizations', 'organization:id,slug,name'])
            ->first();
    }

    /** A visible, purchasable-or-not event of the organization by public ID. */
    public function eventById(Organization $organization, string $publicId): ?Event
    {
        return Event::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $organization->id)
            ->where('public_id', $publicId)
            ->whereIn('status', self::VISIBLE_STATUSES)
            ->whereIn('visibility', [EventVisibility::Public, EventVisibility::Unlisted])
            ->first();
    }

    public function channel(int $organizationId, SalesChannelType $type): ?SalesChannel
    {
        return SalesChannel::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $organizationId)
            ->where('channel_type', $type)
            ->where('status', ActiveStatus::Active)
            ->orderBy('id')
            ->first();
    }

    /**
     * Public ticket types of the event in this channel, each with its current
     * price, whether it can be bought now, and an availability bucket.
     *
     * @return list<array{ticket_type: TicketType, price_minor: int, on_sale: bool, availability: string}>
     */
    public function offer(Event $event, ?SalesChannel $channel): array
    {
        if ($channel === null) {
            return [];
        }

        $now = Carbon::now();
        $types = TicketType::query()->withoutGlobalScope('tenant')
            ->where('event_id', $event->id)
            ->where('visibility', TicketVisibility::Public)
            ->whereIn('status', [TicketTypeStatus::Active, TicketTypeStatus::Paused])
            ->whereHas('salesChannels', static fn ($q) => $q->where('sales_channels.id', $channel->id))
            ->with(['inventory' => static fn ($q) => $q->withoutGlobalScope('tenant'), 'localizations'])
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        /** @var Collection<int, TicketPriceRule> $rules */
        $rules = TicketPriceRule::query()->withoutGlobalScope('tenant')
            ->whereIn('ticket_type_id', $types->pluck('id'))
            ->where('status', ActiveStatus::Active)
            ->get();

        $eventOnSale = $event->status->acceptsReservations() && $event->salesWindowOpen($now);
        $threshold = (int) config('ticketos.storefront.low_availability_threshold');

        $offer = [];
        foreach ($types as $type) {
            // A type that needs an access code is only shown once unlocked (not here).
            if ($type->requiresAccessCode()) {
                continue;
            }
            $available = $type->inventory?->available() ?? 0;
            $offer[] = [
                'ticket_type' => $type,
                'price_minor' => $this->prices->unitPrice($type, $rules, $now)['price_minor'],
                'on_sale' => $eventOnSale && $type->status === TicketTypeStatus::Active && $type->salesWindowOpen($now) && $available > 0,
                'availability' => match (true) {
                    $available <= 0 => 'sold_out',
                    $available <= $threshold => 'limited',
                    default => 'available',
                },
            ];
        }

        return $offer;
    }

    /** @return Builder<Event> */
    private function listed(SalesChannelType $channelType): Builder
    {
        return Event::query()->withoutGlobalScope('tenant')
            ->whereIn('events.status', self::VISIBLE_STATUSES)
            ->where('events.visibility', EventVisibility::Public)
            ->where('events.ends_at', '>', Carbon::now())
            ->whereIn('events.organization_id', Organization::query()->select('id')->where('status', OrganizationStatus::Active))
            // Only events that actually offer something in this channel type.
            ->whereExists(static function ($q) use ($channelType): void {
                $q->selectRaw('1')->from('ticket_types')
                    ->join('ticket_type_sales_channels', 'ticket_type_sales_channels.ticket_type_id', '=', 'ticket_types.id')
                    ->join('sales_channels', 'sales_channels.id', '=', 'ticket_type_sales_channels.sales_channel_id')
                    ->whereColumn('ticket_types.event_id', 'events.id')
                    ->where('ticket_types.visibility', TicketVisibility::Public->value)
                    ->whereIn('ticket_types.status', [TicketTypeStatus::Active->value, TicketTypeStatus::Paused->value])
                    ->where('sales_channels.channel_type', $channelType->value)
                    ->where('sales_channels.status', ActiveStatus::Active->value);
            })
            ->with(['venue' => static fn ($q) => $q->withoutGlobalScope('tenant'), 'localizations', 'organization:id,slug,name'])
            ->orderBy('events.starts_at')->orderBy('events.id');
    }
}
