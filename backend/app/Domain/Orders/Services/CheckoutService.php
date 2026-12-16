<?php

declare(strict_types=1);

namespace App\Domain\Orders\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Customers\Services\CustomerService;
use App\Domain\Inventory\Data\ReservationActor;
use App\Domain\Inventory\Data\ReservationRequest;
use App\Domain\Inventory\Models\Reservation;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Orders\Data\CheckoutRequest;
use App\Domain\Orders\Data\CheckoutResult;
use App\Domain\Orders\Data\CommerceSettings;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\OrderPayments;
use App\Domain\Tickets\Services\TicketIssuer;
use App\Exceptions\ApiException;
use App\Support\Database\RowLockingTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Storefront checkout (ADR-0013 §2): reservation -> order snapshot ->
 * payment (or immediate confirmation of an explicitly free order).
 *
 * Every step is idempotent on the buyer's Idempotency-Key: a retried request
 * returns the same reservation, order and payment, never a second one.
 */
final class CheckoutService
{
    private const NUMBER_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(
        private readonly ReservationService $reservations,
        private readonly OrderPricing $pricing,
        private readonly CustomerService $customers,
        private readonly OrderHistory $history,
        private readonly OrderAccessTokens $tokens,
        private readonly OrderLocks $locks,
        private readonly TicketIssuer $issuer,
        private readonly OrderPayments $payments,
        private readonly OrderNotifier $notifier,
        private readonly RowLockingTransaction $transactions,
    ) {}

    public function checkout(CheckoutRequest $request): CheckoutResult
    {
        $organizationId = $request->event->organization_id;
        $hash = $request->hash();

        $existing = $this->findByKey($organizationId, $request->idempotencyKey);
        if ($existing !== null) {
            return $this->replay($existing, $hash);
        }

        $reservation = $this->reservations->reserve(new ReservationRequest(
            $request->event,
            $request->channel,
            $request->items,
            new ReservationActor(ActorType::Customer),
            // Own key space: a storefront key can never replay an API reservation.
            'sf:'.$request->idempotencyKey,
            $request->promotionCode,
            $request->accessCode,
        ))->reservation;

        $organization = Organization::query()->findOrFail($organizationId);
        $reservation->load(['items.ticketType' => static fn ($q) => $q->withoutGlobalScope('tenant')]);
        $snapshot = $this->pricing->price($reservation, CommerceSettings::for($organization));
        $free = $snapshot['total'] === 0;

        if ($free && ! config('ticketos.commerce.free_orders_enabled')) {
            $this->reservations->release($reservation);

            throw OrderErrors::freeOrdersDisabled();
        }

        try {
            $order = $this->transactions->run(fn (): Order => $this->createOrder($request, $reservation, $snapshot, $free, $hash));
        } catch (UniqueConstraintViolationException $e) {
            $existing = $this->findByKey($organizationId, $request->idempotencyKey) ?? throw $e;

            return $this->replay($existing, $hash);
        }

        Log::info('order.created', ['organization_id' => $organizationId, 'order' => $order->public_id, 'free' => $free, 'total_minor' => $order->total_minor]);

        if ($free) {
            $this->notifier->confirmed($order);

            return new CheckoutResult($order->refresh(), $this->tokens->tokenFor($order->public_id), null, false);
        }

        return $this->withPayment($order, false);
    }

    /**
     * @param  array{lines: list<array<string, int|string|null>>, subtotal: int, discount: int, service_fee: int, tax: int, total: int}  $snapshot
     */
    private function createOrder(CheckoutRequest $request, Reservation $reservation, array $snapshot, bool $free, string $hash): Order
    {
        $customer = $this->customers->upsert($reservation->organization_id, $request->buyer, $request->locale);
        if ($request->organizerMarketingOptIn) {
            $this->customers->recordMarketingConsent($customer, 'storefront_checkout', ['channel' => $request->channel->key, 'event' => $request->event->public_id]);
        }

        // Set up front (same format as HasUlids) so the access token hash can be stored with the row.
        $publicId = strtolower((string) Str::ulid());

        $order = new Order;
        $order->forceFill([
            'public_id' => $publicId,
            'organization_id' => $reservation->organization_id,
            'event_id' => $reservation->event_id,
            'customer_id' => $customer->id,
            'sales_channel_id' => $reservation->sales_channel_id,
            'reservation_id' => $reservation->id,
            'promotion_id' => $reservation->promotion_id,
            'order_number' => $this->orderNumber($reservation->organization_id),
            'status' => OrderStatus::PendingPayment,
            'currency' => $reservation->currency,
            'subtotal_minor' => $snapshot['subtotal'],
            'discount_minor' => $snapshot['discount'],
            'service_fee_minor' => $snapshot['service_fee'],
            'tax_minor' => $snapshot['tax'],
            'total_minor' => $snapshot['total'],
            'is_free' => $free,
            'locale' => $request->locale,
            'access_token_hash' => $this->tokens->hash($this->tokens->tokenFor($publicId)),
            'idempotency_key' => $request->idempotencyKey,
            'request_hash' => $hash,
            // Historical snapshot: what the buyer entered for this order.
            'buyer_snapshot_json' => [
                'email' => $customer->email,
                'first_name' => $customer->first_name,
                'last_name' => $customer->last_name,
            ],
            'expires_at' => $reservation->expires_at,
        ])->save();

        foreach ($snapshot['lines'] as $line) {
            $item = new OrderItem;
            $item->forceFill(['order_id' => $order->id, ...$line])->save();
        }
        $this->history->record($order, null, OrderStatus::PendingPayment, 'checkout', ActorType::Customer);

        if ($free) {
            // Explicitly free order: no payment exists or is needed.
            if (! $this->reservations->convertInTransaction($reservation->id)) {
                throw OrderErrors::checkoutExpired();
            }
            $this->history->transition($order, OrderStatus::Paid, 'free_order', attributes: ['paid_at' => Carbon::now()]);
            $this->issuer->issue($order);
        }

        return $order;
    }

    private function withPayment(Order $order, bool $replayed): CheckoutResult
    {
        $token = $this->tokens->tokenFor($order->public_id);
        if ($order->status !== OrderStatus::PendingPayment || $order->is_free) {
            return new CheckoutResult($order, $token, $this->latestPayment($order), $replayed);
        }

        try {
            $payment = $this->payments->start($order);
        } catch (ApiException $e) {
            return new CheckoutResult($order->refresh(), $token, $this->latestPayment($order), $replayed, $e->errorCode);
        }

        return new CheckoutResult($order->refresh(), $token, $payment, $replayed);
    }

    private function latestPayment(Order $order): ?Payment
    {
        return Payment::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->orderByDesc('attempt')->first();
    }

    private function replay(Order $order, string $hash): CheckoutResult
    {
        if (! hash_equals($order->request_hash, $hash)) {
            throw OrderErrors::idempotencyConflict();
        }

        $payment = $this->latestPayment($order);
        // A replay after a failed provider call tries to start the payment again.
        if ($payment === null || $payment->status === PaymentStatus::CreationFailed) {
            return $this->withPayment($order, true);
        }

        return new CheckoutResult($order, $this->tokens->tokenFor($order->public_id), $payment, true);
    }

    private function findByKey(int $organizationId, string $key): ?Order
    {
        return Order::query()->withoutGlobalScope('tenant')->where('organization_id', $organizationId)->where('idempotency_key', $key)->first();
    }

    private function orderNumber(int $organizationId): string
    {
        do {
            $chars = '';
            for ($i = 0; $i < 8; $i++) {
                $chars .= self::NUMBER_ALPHABET[random_int(0, strlen(self::NUMBER_ALPHABET) - 1)];
            }
            $number = 'TO-'.$chars;
        } while (Order::query()->withoutGlobalScope('tenant')->where('organization_id', $organizationId)->where('order_number', $number)->exists());

        return $number;
    }
}
