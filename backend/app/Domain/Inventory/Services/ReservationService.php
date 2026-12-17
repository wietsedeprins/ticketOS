<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Events\Models\Event;
use App\Domain\Inventory\Data\ReservationRequest;
use App\Domain\Inventory\Data\ReservationResult;
use App\Domain\Inventory\Enums\ReservationStatus;
use App\Domain\Inventory\Models\Inventory;
use App\Domain\Inventory\Models\Reservation;
use App\Domain\Inventory\Models\ReservationItem;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Ticketing\Enums\ActiveStatus;
use App\Domain\Ticketing\Enums\TicketTypeStatus;
use App\Domain\Ticketing\Enums\TicketVisibility;
use App\Domain\Ticketing\Models\TicketPriceRule;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Ticketing\Services\PriceCalculator;
use App\Support\Database\RowLockingTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * The single reservation engine for every sales channel (PRD §3.2,
 * Architecture §6, ADR-0012).
 *
 * Lock order, identical in every transaction that touches stock:
 *   1. reservation row (release/expire/convert only), FOR UPDATE
 *   2. event row, shared lock (reserve only)
 *   3. inventory rows, FOR UPDATE, ascending id
 *   4. promotion row, FOR UPDATE
 * New reservation rows are inserted last. Stock changes are conditional
 * UPDATEs on top of the row locks, and the database CHECK constraint
 * rejects any write that would oversell or go negative.
 *
 * Leaving the `active` status happens exactly once: the reservation row is
 * locked and its status re-read inside the transaction.
 */
final class ReservationService
{
    /** Retries of a transaction that hit a deadlock/lock wait (InnoDB rolls it back). */
    private const TRANSACTION_ATTEMPTS = 5;

    public function __construct(
        private readonly PriceCalculator $prices,
        private readonly RowLockingTransaction $transactions,
    ) {}

    public function reserve(ReservationRequest $request): ReservationResult
    {
        $organizationId = $request->event->organization_id;
        $hash = $request->hash();

        $existing = $this->findByKey($organizationId, $request->idempotencyKey);
        if ($existing !== null) {
            return $this->replay($existing, $hash);
        }

        try {
            $reservation = $this->transactions->run(fn (): Reservation => $this->reserveLocked($request, $hash), self::TRANSACTION_ATTEMPTS);
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent request with the same key committed first.
            $existing = $this->findByKey($organizationId, $request->idempotencyKey);
            if ($existing === null) {
                throw $e;
            }

            return $this->replay($existing, $hash);
        }

        Log::info('reservation.created', [
            'organization_id' => $organizationId,
            'reservation' => $reservation->public_id,
            'event_id' => $request->event->id,
            'quantity' => array_sum($request->items),
        ]);

        return new ReservationResult($reservation, false);
    }

    /** Client gives the inventory back before expiry. */
    public function release(Reservation $reservation): Reservation
    {
        $this->finish($reservation->id, ReservationStatus::Released);

        $fresh = $this->reload($reservation->id);
        if ($fresh->status !== ReservationStatus::Released && $fresh->status !== ReservationStatus::Expired) {
            throw InventoryErrors::reservationNotActive($fresh->status->value);
        }

        return $fresh;
    }

    /**
     * Turns held inventory into sold inventory. Called by the order flow
     * after a confirmed payment or an explicit free order (Sprint 3); an
     * expired reservation can never be converted.
     */
    public function convert(Reservation $reservation): Reservation
    {
        $this->transactions->run(function () use ($reservation): void {
            $locked = $this->lockReservation($reservation->id);

            if ($locked === null || ! $locked->isHolding(Carbon::now())) {
                throw InventoryErrors::reservationNotActive($locked?->status->value ?? 'missing');
            }

            $items = $this->itemsOf($locked);
            foreach ($this->lockInventories($items->pluck('inventory_id')->all()) as $inventory) {
                $quantity = (int) $items->where('inventory_id', $inventory->id)->sum('quantity');
                $this->applyDelta($inventory->id, -$quantity, $quantity);
            }

            $locked->forceFill(['status' => ReservationStatus::Converted, 'converted_at' => Carbon::now()])->save();
        }, self::TRANSACTION_ATTEMPTS);

        return $this->reload($reservation->id);
    }

    /**
     * Converts a holding reservation inside the caller's transaction (the
     * order flow, which already holds the order lock). Returns false when the
     * reservation is no longer holding; the caller then tries reclaim().
     */
    public function convertInTransaction(int $reservationId): bool
    {
        $this->assertInTransaction();
        $locked = $this->lockReservation($reservationId);
        if ($locked === null || ! $locked->isHolding(Carbon::now())) {
            return false;
        }
        $this->convertLocked($locked);

        return true;
    }

    /**
     * A payment was confirmed after its reservation had already expired or
     * been released (ADR-0013 §5). Sells the same quantities again if, and
     * only if, the stock (and the promotion's usage limit) still allows it;
     * all-or-nothing. On false the caller refunds the payment instead.
     */
    public function reclaim(int $reservationId): bool
    {
        $this->assertInTransaction();
        $locked = $this->lockReservation($reservationId);
        if ($locked === null) {
            return false;
        }
        if ($locked->status === ReservationStatus::Converted) {
            return true;
        }
        if ($locked->status === ReservationStatus::Active) {
            // Past expires_at but not yet expired by the job: the stock is
            // still held for this reservation, so it can be sold as is.
            $this->convertLocked($locked);

            return true;
        }

        try {
            DB::transaction(function () use ($locked): void {
                $items = $this->itemsOf($locked);
                foreach ($this->lockInventories($items->pluck('inventory_id')->all()) as $inventory) {
                    $quantity = (int) $items->where('inventory_id', $inventory->id)->sum('quantity');
                    $sold = DB::table('inventory')->where('id', $inventory->id)
                        ->whereRaw('reserved_quantity + sold_quantity + ? <= total_quantity', [$quantity])
                        ->update(['sold_quantity' => DB::raw('sold_quantity + '.$quantity), 'version' => DB::raw('version + 1'), 'updated_at' => Carbon::now()]);
                    if ($sold !== 1) {
                        throw new ReclaimFailed;
                    }
                }
                if ($locked->promotion_id !== null) {
                    Promotion::query()->withoutGlobalScope('tenant')->whereKey($locked->promotion_id)->lockForUpdate()->first();
                    $claimed = DB::table('promotions')->where('id', $locked->promotion_id)
                        ->where(static fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
                        ->update(['usage_count' => DB::raw('usage_count + 1'), 'updated_at' => Carbon::now()]);
                    if ($claimed !== 1) {
                        throw new ReclaimFailed;
                    }
                }
                $locked->forceFill(['status' => ReservationStatus::Converted, 'converted_at' => Carbon::now()])->save();
            });
        } catch (ReclaimFailed) {
            return false;
        }

        Log::info('reservation.reclaimed', ['organization_id' => $locked->organization_id, 'reservation' => $locked->public_id]);

        return true;
    }

    /**
     * Gives sold tickets back to the pool (refund/cancellation of tickets).
     * Runs inside the caller's transaction.
     *
     * @param  array<int, int>  $quantitiesByTicketType  ticket_type_id => quantity
     */
    public function returnSold(array $quantitiesByTicketType): void
    {
        $this->assertInTransaction();
        if ($quantitiesByTicketType === []) {
            return;
        }
        $inventories = Inventory::query()->withoutGlobalScope('tenant')
            ->whereIn('ticket_type_id', array_keys($quantitiesByTicketType))->pluck('id', 'ticket_type_id');

        foreach ($this->lockInventories($inventories->values()->all()) as $inventory) {
            $quantity = $quantitiesByTicketType[$inventory->ticket_type_id] ?? 0;
            if ($quantity < 1) {
                continue;
            }
            $updated = DB::table('inventory')->where('id', $inventory->id)->where('sold_quantity', '>=', $quantity)
                ->update(['sold_quantity' => DB::raw('sold_quantity - '.$quantity), 'version' => DB::raw('version + 1'), 'updated_at' => Carbon::now()]);
            if ($updated !== 1) {
                throw new LogicException("Inventory invariant would be violated for inventory {$inventory->id}.");
            }
        }
    }

    /**
     * Expires due reservations. Safe to run concurrently (scheduler, manual
     * command, lazy expiry on read): each reservation is released once.
     *
     * @return int number of reservations this call expired
     */
    public function expireDue(int $limit = 500): int
    {
        $ids = Reservation::query()->withoutGlobalScope('tenant')
            ->where('status', ReservationStatus::Active)
            ->where('expires_at', '<=', Carbon::now())
            ->orderBy('expires_at')
            ->limit($limit)
            ->pluck('id');

        $expired = 0;
        foreach ($ids as $id) {
            if ($this->finish((int) $id, ReservationStatus::Expired)) {
                $expired++;
            }
        }

        if ($expired > 0) {
            Log::info('reservation.expired_batch', ['count' => $expired]);
        }

        return $expired;
    }

    /** Expires one reservation if it is due (used when a reservation is read). */
    public function expireIfDue(Reservation $reservation): Reservation
    {
        if ($reservation->status === ReservationStatus::Active && ! $reservation->expires_at->isFuture()) {
            $this->finish($reservation->id, ReservationStatus::Expired);

            return $this->reload($reservation->id);
        }

        return $reservation;
    }

    /**
     * Releases every active reservation of an event (event cancelled).
     *
     * @return int number of reservations released
     */
    public function releaseAllForEvent(Event $event): int
    {
        $ids = Reservation::query()->withoutGlobalScope('tenant')
            ->where('event_id', $event->id)
            ->where('status', ReservationStatus::Active)
            ->pluck('id');

        $released = 0;
        foreach ($ids as $id) {
            if ($this->finish((int) $id, ReservationStatus::Released)) {
                $released++;
            }
        }

        return $released;
    }

    private function reserveLocked(ReservationRequest $request, string $hash): Reservation
    {
        $now = Carbon::now();

        /** @var Event $event */
        $event = Event::query()->withoutGlobalScope('tenant')->whereKey($request->event->id)->sharedLock()->firstOrFail();
        $this->assertSellable($event, $request, $now);

        $ticketTypes = $this->sellableTicketTypes($event, $request, $now);
        $rules = TicketPriceRule::query()->withoutGlobalScope('tenant')
            ->whereIn('ticket_type_id', $ticketTypes->pluck('id'))
            ->where('status', ActiveStatus::Active)
            ->get();
        $promotion = $request->promotionCode === null ? null : $this->findPromotion($event, $request->promotionCode);

        // Lock order step 3: inventory rows, ascending id.
        $inventories = $this->lockInventories($ticketTypes->map(static fn (TicketType $t): int => $t->inventory->id)->all());

        $shortages = [];
        foreach ($ticketTypes as $publicId => $ticketType) {
            $inventory = $inventories->firstWhere('ticket_type_id', $ticketType->id);
            $requested = $request->items[$publicId];
            if ($inventory === null || $inventory->available() < $requested) {
                $shortages[] = ['ticket_type_id' => (string) $publicId, 'requested' => $requested, 'available' => $inventory?->available() ?? 0];
            }
        }
        if ($shortages !== []) {
            throw InventoryErrors::unavailable($shortages);
        }

        foreach ($ticketTypes as $publicId => $ticketType) {
            $this->applyDelta($ticketType->inventory->id, $request->items[$publicId], 0);
        }

        // Lock order step 4: the promotion row.
        if ($promotion !== null) {
            $promotion = $this->claimPromotion($promotion, $ticketTypes);
        }

        return $this->createReservation($request, $event, $ticketTypes, $rules, $promotion, $hash, $now);
    }

    private function assertSellable(Event $event, ReservationRequest $request, Carbon $now): void
    {
        // Selling requires an organization activated by the platform (ADR-0011 §12).
        $organization = Organization::query()->whereKey($event->organization_id)->first(['id', 'status']);
        if ($organization?->status !== OrganizationStatus::Active) {
            throw InventoryErrors::organizationNotActive();
        }

        if (! $event->status->acceptsReservations()) {
            throw InventoryErrors::eventNotOnSale($event->status->value);
        }

        if (! $event->salesWindowOpen($now)) {
            throw InventoryErrors::salesWindowClosed();
        }

        if ($request->channel->organization_id !== $event->organization_id || $request->channel->status !== ActiveStatus::Active) {
            throw InventoryErrors::channelInactive();
        }
    }

    /**
     * Ticket types of the request, keyed by public ID, each validated for
     * status, visibility/access code, sales window, channel and limits.
     *
     * @return Collection<string, TicketType>
     */
    private function sellableTicketTypes(Event $event, ReservationRequest $request, Carbon $now): Collection
    {
        /** @var Collection<string, TicketType> $ticketTypes */
        $ticketTypes = TicketType::query()->withoutGlobalScope('tenant')
            ->where('event_id', $event->id)
            ->whereIn('public_id', array_keys($request->items))
            ->with(['inventory' => static fn ($q) => $q->withoutGlobalScope('tenant'), 'salesChannels:id'])
            ->get()
            ->keyBy('public_id');

        $accessHash = $request->accessCode === null ? null : TicketType::hashAccessCode($request->accessCode);
        $total = 0;

        foreach ($request->items as $publicId => $quantity) {
            $publicId = (string) $publicId;
            $ticketType = $ticketTypes->get($publicId);

            $unlocked = $ticketType !== null
                && (! $ticketType->requiresAccessCode() || ($accessHash !== null && hash_equals($ticketType->access_code_hash, $accessHash)));
            $hiddenWithoutCode = $ticketType !== null && $ticketType->visibility === TicketVisibility::Hidden && ! $ticketType->requiresAccessCode();

            if ($ticketType === null || ! $unlocked || $ticketType->status === TicketTypeStatus::Draft || $ticketType->status === TicketTypeStatus::Archived) {
                throw InventoryErrors::ticketTypeUnavailable($publicId);
            }
            // Hidden ticket types without a code are only sold off-storefront.
            if ($hiddenWithoutCode && ! in_array($request->channel->channel_type->value, (array) config('ticketos.inventory.hidden_ticket_channels'), true)) {
                throw InventoryErrors::ticketTypeUnavailable($publicId);
            }
            if ($ticketType->status !== TicketTypeStatus::Active) {
                throw InventoryErrors::ticketTypeNotOnSale($publicId);
            }
            if (! $ticketType->salesWindowOpen($now)) {
                throw InventoryErrors::salesWindowClosed($publicId);
            }
            if (! $ticketType->salesChannels->contains('id', $request->channel->id)) {
                throw InventoryErrors::notInChannel($publicId);
            }
            if ($quantity < $ticketType->min_per_order) {
                throw InventoryErrors::belowMinimum($publicId, $ticketType->min_per_order);
            }
            if ($quantity > $ticketType->max_per_order) {
                throw InventoryErrors::aboveMaximum($publicId, $ticketType->max_per_order);
            }
            if ($ticketType->inventory === null) {
                throw new LogicException("Ticket type {$ticketType->id} has no inventory row.");
            }

            $total += $quantity;
        }

        if ($total > $event->maxTicketsPerOrder()) {
            throw InventoryErrors::orderLimitExceeded($event->maxTicketsPerOrder());
        }

        return $ticketTypes;
    }

    private function findPromotion(Event $event, string $code): Promotion
    {
        $promotion = Promotion::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $event->organization_id)
            ->where('code', Promotion::normalizeCode($code))
            ->first();

        if ($promotion === null || ! $promotion->isRedeemableAt(Carbon::now())
            || ($promotion->event_id !== null && $promotion->event_id !== $event->id)
            || ($promotion->currency !== null && $promotion->currency !== $event->currency)) {
            throw InventoryErrors::promotionInvalid();
        }

        return $promotion;
    }

    /**
     * Locks the promotion and counts one use. A code that applies to none of
     * the requested ticket types is invalid for this request.
     *
     * @param  Collection<string, TicketType>  $ticketTypes
     */
    private function claimPromotion(Promotion $promotion, Collection $ticketTypes): Promotion
    {
        /** @var Promotion $locked */
        $locked = Promotion::query()->withoutGlobalScope('tenant')->whereKey($promotion->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isRedeemableAt(Carbon::now()) || $this->discountedTicketTypeIds($locked, $ticketTypes) === []) {
            throw InventoryErrors::promotionInvalid();
        }

        $claimed = DB::table('promotions')
            ->where('id', $locked->id)
            ->where(static fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
            ->update(['usage_count' => DB::raw('usage_count + 1'), 'updated_at' => Carbon::now()]);

        if ($claimed !== 1) {
            throw InventoryErrors::promotionExhausted();
        }

        return $locked;
    }

    /**
     * @param  Collection<string, TicketType>  $ticketTypes
     * @return list<int>
     */
    private function discountedTicketTypeIds(Promotion $promotion, Collection $ticketTypes): array
    {
        $limitedTo = $promotion->ticketTypes()->pluck('ticket_types.id')->all();
        $ids = $ticketTypes->pluck('id')->all();

        return array_values($limitedTo === [] ? $ids : array_intersect($ids, $limitedTo));
    }

    /**
     * @param  Collection<string, TicketType>  $ticketTypes
     * @param  Collection<int, TicketPriceRule>  $rules
     */
    private function createReservation(ReservationRequest $request, Event $event, Collection $ticketTypes, Collection $rules, ?Promotion $promotion, string $hash, Carbon $now): Reservation
    {
        $discounted = $promotion === null ? [] : $this->discountedTicketTypeIds($promotion, $ticketTypes);
        $lines = [];
        $subtotal = 0;
        $discount = 0;

        foreach ($ticketTypes->sortBy('id') as $publicId => $ticketType) {
            $quantity = $request->items[$publicId];
            $price = $this->prices->unitPrice($ticketType, $rules, $now);
            $lineSubtotal = $price['price_minor'] * $quantity;
            $lineDiscount = in_array($ticketType->id, $discounted, true)
                ? $this->prices->lineDiscount($price['price_minor'], $quantity, $promotion)
                : 0;

            $lines[] = [
                'ticket_type_id' => $ticketType->id,
                'inventory_id' => $ticketType->inventory->id,
                'price_rule_id' => $price['price_rule_id'],
                'description_snapshot' => mb_substr($ticketType->name, 0, 200),
                'quantity' => $quantity,
                'unit_price_minor' => $price['price_minor'],
                'discount_minor' => $lineDiscount,
                'line_total_minor' => $lineSubtotal - $lineDiscount,
            ];
            $subtotal += $lineSubtotal;
            $discount += $lineDiscount;
        }

        $reservation = new Reservation;
        $reservation->forceFill([
            'organization_id' => $event->organization_id,
            'event_id' => $event->id,
            'sales_channel_id' => $request->channel->id,
            'promotion_id' => $promotion?->id,
            'status' => ReservationStatus::Active,
            'currency' => $event->currency,
            'subtotal_minor' => $subtotal,
            'discount_minor' => $discount,
            'total_minor' => $subtotal - $discount,
            // Server-defined; clients cannot choose or extend it.
            'expires_at' => $now->copy()->addMinutes((int) config('ticketos.inventory.reservation_ttl_minutes')),
            'idempotency_key' => $request->idempotencyKey,
            'request_hash' => $hash,
            'actor_type' => $request->actor->type->value,
            'created_by_user_id' => $request->actor->userId,
            'api_credential_id' => $request->actor->credentialId,
        ])->save();

        foreach ($lines as $line) {
            $item = new ReservationItem;
            $item->forceFill(['reservation_id' => $reservation->id, ...$line])->save();
        }

        return $reservation->load('items');
    }

    /**
     * Moves an active reservation to a final status and gives its inventory
     * (and promotion use) back. Returns false when another process already
     * finished it, or when it is not yet due for expiry.
     */
    private function finish(int $reservationId, ReservationStatus $target): bool
    {
        return $this->transactions->run(function () use ($reservationId, $target): bool {
            $now = Carbon::now();
            $locked = $this->lockReservation($reservationId);

            if ($locked === null || $locked->status !== ReservationStatus::Active) {
                return false;
            }
            if ($target === ReservationStatus::Expired && $locked->expires_at->gt($now)) {
                return false;
            }
            // A release after the expiry moment is recorded as an expiry.
            if ($target === ReservationStatus::Released && ! $locked->expires_at->gt($now)) {
                $target = ReservationStatus::Expired;
            }

            $items = $this->itemsOf($locked);
            foreach ($this->lockInventories($items->pluck('inventory_id')->all()) as $inventory) {
                $quantity = (int) $items->where('inventory_id', $inventory->id)->sum('quantity');
                $this->applyDelta($inventory->id, -$quantity, 0);
            }

            if ($locked->promotion_id !== null) {
                Promotion::query()->withoutGlobalScope('tenant')->whereKey($locked->promotion_id)->lockForUpdate()->first();
                DB::table('promotions')->where('id', $locked->promotion_id)->where('usage_count', '>', 0)
                    ->update(['usage_count' => DB::raw('usage_count - 1'), 'updated_at' => $now]);
            }

            $locked->forceFill([
                'status' => $target,
                $target === ReservationStatus::Expired ? 'expired_at' : 'released_at' => $now,
            ])->save();

            return true;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Changes reserved (and sold) quantities of one locked inventory row.
     * The WHERE clause re-checks the invariant; the CHECK constraint is the
     * final guard. Anything but exactly one updated row is a bug.
     */
    private function applyDelta(int $inventoryId, int $reservedDelta, int $soldDelta): void
    {
        $query = DB::table('inventory')->where('id', $inventoryId);

        if ($reservedDelta > 0) {
            $query->whereRaw('reserved_quantity + sold_quantity + ? <= total_quantity', [$reservedDelta]);
        } elseif ($reservedDelta < 0) {
            $query->where('reserved_quantity', '>=', -$reservedDelta);
        }

        $updated = $query->update([
            'reserved_quantity' => DB::raw('reserved_quantity '.($reservedDelta >= 0 ? '+ ' : '- ').abs($reservedDelta)),
            'sold_quantity' => DB::raw('sold_quantity + '.$soldDelta),
            'version' => DB::raw('version + 1'),
            'updated_at' => Carbon::now(),
        ]);

        if ($updated !== 1) {
            throw new LogicException("Inventory invariant would be violated for inventory {$inventoryId}.");
        }
    }

    /**
     * @param  list<int>  $inventoryIds
     * @return Collection<int, Inventory>
     */
    private function lockInventories(array $inventoryIds): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $inventoryIds)));
        sort($ids);

        return Inventory::query()->withoutGlobalScope('tenant')
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function convertLocked(Reservation $locked): void
    {
        $items = $this->itemsOf($locked);
        foreach ($this->lockInventories($items->pluck('inventory_id')->all()) as $inventory) {
            $quantity = (int) $items->where('inventory_id', $inventory->id)->sum('quantity');
            $this->applyDelta($inventory->id, -$quantity, $quantity);
        }
        $locked->forceFill(['status' => ReservationStatus::Converted, 'converted_at' => Carbon::now()])->save();
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('This inventory operation runs inside the caller\'s transaction.');
        }
    }

    private function lockReservation(int $reservationId): ?Reservation
    {
        return Reservation::query()->withoutGlobalScope('tenant')->whereKey($reservationId)->lockForUpdate()->first();
    }

    /**
     * @return Collection<int, ReservationItem>
     */
    private function itemsOf(Reservation $reservation): Collection
    {
        return ReservationItem::query()->where('reservation_id', $reservation->id)->get();
    }

    private function findByKey(int $organizationId, string $key): ?Reservation
    {
        return Reservation::query()->withoutGlobalScope('tenant')
            ->where('organization_id', $organizationId)
            ->where('idempotency_key', $key)
            ->first();
    }

    private function replay(Reservation $existing, string $hash): ReservationResult
    {
        if (! hash_equals($existing->request_hash, $hash)) {
            throw InventoryErrors::idempotencyConflict();
        }

        return new ReservationResult($existing->load('items'), true);
    }

    private function reload(int $id): Reservation
    {
        return Reservation::query()->withoutGlobalScope('tenant')->with('items')->findOrFail($id);
    }
}
