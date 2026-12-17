<?php

declare(strict_types=1);

namespace App\Domain\Payments\Services;

use App\Domain\Events\Models\Event;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderHistory;
use App\Domain\Orders\Services\OrderLocks;
use App\Domain\Orders\Services\OrderNotifier;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Data\CreatePaymentRequest;
use App\Domain\Payments\Data\ProviderPayment;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Exceptions\ProviderRejected;
use App\Domain\Payments\Exceptions\ProviderUnavailable;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Tickets\Services\TicketIssuer;
use App\Support\Database\RowLockingTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Payment lifecycle of an order (ADR-0013 §5).
 *
 * The provider is the only source of payment truth. Whatever triggers an
 * update (webhook, buyer poll, sync job, provider answer on create), the
 * state that is applied is always one this server fetched from the provider
 * itself; webhook bodies and browser redirects are never trusted.
 *
 * Payment status only moves forward (PaymentStatus::canMoveTo), so retried
 * and out-of-order notifications converge on the same result. Tickets are
 * issued in the same transaction that records the payment as paid, under
 * the order lock: issuing twice is impossible.
 */
final class OrderPayments
{
    public function __construct(
        private readonly PaymentProviders $providers,
        private readonly PaymentAccountResolver $accounts,
        private readonly ReservationService $reservations,
        private readonly RefundService $refunds,
        private readonly TicketIssuer $issuer,
        private readonly OrderHistory $history,
        private readonly OrderNotifier $notifier,
        private readonly OrderLocks $locks,
        private readonly RowLockingTransaction $transactions,
    ) {}

    /**
     * Starts a payment for a pending order, or returns the payment already in
     * progress. Provider call outside any transaction (CLAUDE.md §6).
     */
    public function start(Order $order): Payment
    {
        /** @var array{0: Payment, 1: bool} $prepared */
        $prepared = $this->transactions->run(fn (): array => $this->prepare($order->id));
        [$payment, $isNew] = $prepared;
        if (! $isNew) {
            return $payment;
        }

        $payment->load('account');
        /** @var Event $event */
        $event = Event::query()->withoutGlobalScope('tenant')->findOrFail($order->event_id);

        try {
            $state = $this->providers->get($payment->account->provider)->createPayment($payment->account, new CreatePaymentRequest(
                $payment->amount_minor,
                $payment->currency,
                mb_substr($event->name.' – '.$order->order_number, 0, 200),
                config('ticketos.frontend.storefront_url').'/orders/'.$order->public_id.'/return',
                config('ticketos.payments.webhook_base_url').'/api/v1/webhooks/payments/'.$payment->account->provider,
                $payment->public_id,
                $order->expires_at,
                $order->locale,
            ));
        } catch (ProviderUnavailable|ProviderRejected $e) {
            $this->markCreationFailed($payment, $e instanceof ProviderRejected ? $e->reason : 'provider_unavailable');

            throw PaymentErrors::providerUnavailable();
        }

        $this->apply($payment, $state);

        return $payment->refresh();
    }

    /**
     * Applies a provider state this server fetched itself. Idempotent and
     * order-independent.
     */
    public function apply(Payment $payment, ProviderPayment $state): void
    {
        if ($state->merchantReference !== $payment->public_id || $state->amountMinor !== $payment->amount_minor || $state->currency !== $payment->currency) {
            Log::error('payment.provider_mismatch', ['organization_id' => $payment->organization_id, 'payment' => $payment->public_id]);

            return;
        }

        /** @var array{issued: bool, refund: ?Refund, order: Order} $outcome */
        $outcome = $this->transactions->run(function () use ($payment, $state): array {
            $order = $this->locks->order($payment->order_id);
            $locked = $this->locks->payment($payment->id);
            $none = ['issued' => false, 'refund' => null, 'order' => $order];

            if ($locked->provider_payment_ref !== null && $locked->provider_payment_ref !== $state->ref) {
                Log::error('payment.provider_ref_mismatch', ['payment' => $locked->public_id]);

                return $none;
            }

            $changes = ['provider_payment_ref' => $state->ref, 'last_synced_at' => Carbon::now()];
            $moves = $locked->status->canMoveTo($state->status);
            if ($moves) {
                $changes['status'] = $state->status;
                $changes['paid_at'] = $state->status === PaymentStatus::Paid ? Carbon::now() : $locked->paid_at;
                $changes['failed_at'] = $state->status->rank() === 3 ? Carbon::now() : $locked->failed_at;
            }
            $final = ($moves ? $state->status : $locked->status)->isFinal();
            $changes['checkout_url'] = $final ? null : ($state->checkoutUrl ?? $locked->checkout_url);
            $locked->forceFill($changes)->save();

            if (! $moves) {
                return $none;
            }
            Log::info('payment.status_changed', ['organization_id' => $locked->organization_id, 'payment' => $locked->public_id, 'status' => $state->status->value]);

            return $state->status === PaymentStatus::Paid ? $this->onPaid($order, $locked) : $none;
        });

        if ($outcome['issued']) {
            $this->notifier->confirmed($outcome['order']);
        }
        if ($outcome['refund'] !== null) {
            $this->refunds->submit($outcome['refund']);
        }
    }

    /** Fetches the provider state of one payment and applies it. */
    public function sync(Payment $payment): void
    {
        $payment->loadMissing('account');
        if ($payment->provider_payment_ref === null) {
            // The create call never returned. Without a provider reference
            // there is nothing to ask; give up on it after the sync delay.
            if ($payment->status === PaymentStatus::Created && $payment->created_at->lte(Carbon::now()->subSeconds((int) config('ticketos.payments.sync_after_seconds')))) {
                $this->markCreationFailed($payment, 'creation_timeout');
            }

            return;
        }

        try {
            $state = $this->providers->get($payment->account->provider)->retrievePayment($payment->account, $payment->provider_payment_ref);
        } catch (ProviderUnavailable|ProviderRejected $e) {
            Log::warning('payment.sync_failed', ['payment' => $payment->public_id]);

            return;
        }

        $this->apply($payment, $state);
    }

    /** Buyer status poll: ask the provider, at most every poll_sync_seconds per payment. */
    public function syncForPoll(Order $order): void
    {
        $before = Carbon::now()->subSeconds((int) config('ticketos.payments.poll_sync_seconds'));
        $payments = Payment::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)
            ->whereIn('status', PaymentStatus::inProgress())
            ->where(static fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<=', $before))
            ->get();

        foreach ($payments as $payment) {
            $this->sync($payment);
        }
    }

    /** Payments in progress without a recent provider update (missed webhooks). */
    public function syncDue(): int
    {
        $before = Carbon::now()->subSeconds((int) config('ticketos.payments.sync_after_seconds'));
        $payments = Payment::query()->withoutGlobalScope('tenant')
            ->whereIn('status', PaymentStatus::inProgress())
            ->where('created_at', '<=', $before)
            ->where(static fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<=', $before))
            ->orderBy('id')
            ->limit((int) config('ticketos.payments.sync_batch_size'))
            ->get();

        foreach ($payments as $payment) {
            $this->sync($payment);
        }

        return $payments->count();
    }

    /**
     * Expires unpaid orders past their deadline. Payments in progress are
     * synced first, so a payment that just succeeded is not lost; a payment
     * that succeeds even later is handled by onPaid (reclaim or refund).
     */
    public function expireDue(int $limit = 200): int
    {
        $orders = Order::query()->withoutGlobalScope('tenant')
            ->where('status', OrderStatus::PendingPayment)
            ->where('expires_at', '<=', Carbon::now())
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();

        $expired = 0;
        foreach ($orders as $order) {
            $inProgress = Payment::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->whereIn('status', PaymentStatus::inProgress())->get();
            foreach ($inProgress as $payment) {
                $this->sync($payment);
            }

            $done = $this->transactions->run(function () use ($order): bool {
                $locked = $this->locks->order($order->id);
                if ($locked->status !== OrderStatus::PendingPayment || $locked->expires_at->isFuture()) {
                    return false;
                }
                $this->history->transition($locked, OrderStatus::Expired, 'payment_deadline_passed', attributes: ['expired_at' => Carbon::now()]);

                return true;
            });

            if ($done) {
                $expired++;
                $this->cancelInProgress($order);
                $this->reservations->expireIfDue($order->reservation()->withoutGlobalScope('tenant')->firstOrFail());
            }
        }

        if ($expired > 0) {
            Log::info('order.expired_batch', ['count' => $expired]);
        }

        return $expired;
    }

    /** Asks the provider to cancel open payments of an order that can no longer be paid. */
    public function cancelInProgress(Order $order): void
    {
        $payments = Payment::query()->withoutGlobalScope('tenant')->with('account')->where('order_id', $order->id)->whereIn('status', PaymentStatus::inProgress())->get();
        foreach ($payments as $payment) {
            if ($payment->provider_payment_ref === null) {
                $this->markCreationFailed($payment, 'order_closed');

                continue;
            }
            try {
                $state = $this->providers->get($payment->account->provider)->cancelPayment($payment->account, $payment->provider_payment_ref);
            } catch (ProviderUnavailable|ProviderRejected) {
                // Not cancellable (e.g. already paid): the sync applies whatever it became.
                $this->sync($payment);

                continue;
            }
            $this->apply($payment, $state);
        }
    }

    /** @return array{0: Payment, 1: bool} payment, and whether the provider must still create it */
    private function prepare(int $orderId): array
    {
        $order = $this->locks->order($orderId);
        if ($order->status !== OrderStatus::PendingPayment || $order->is_free) {
            throw PaymentErrors::orderNotPayable($order->status->value);
        }
        if (! $order->expires_at->isFuture()) {
            throw PaymentErrors::orderNotPayable('expired');
        }

        $payments = Payment::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->orderBy('attempt')->lockForUpdate()->get();
        $current = $payments->last();
        if ($current !== null && $current->status->isInProgress()) {
            return [$current, false];
        }
        if ($payments->count() >= (int) config('ticketos.payments.max_attempts_per_order')) {
            throw PaymentErrors::tooManyAttempts();
        }

        $organization = Organization::query()->findOrFail($order->organization_id);
        $account = $this->accounts->for($organization);

        $payment = new Payment;
        $payment->forceFill([
            'organization_id' => $order->organization_id,
            'order_id' => $order->id,
            'payment_account_id' => $account->id,
            'provider' => $account->provider,
            'settlement_model' => $account->settlement_model,
            'attempt' => ($current?->attempt ?? 0) + 1,
            'status' => PaymentStatus::Created,
            'amount_minor' => $order->total_minor,
            'currency' => $order->currency,
        ])->save();

        Log::info('payment.created', ['organization_id' => $order->organization_id, 'order' => $order->public_id, 'payment' => $payment->public_id, 'attempt' => $payment->attempt]);

        return [$payment, true];
    }

    /**
     * The provider confirmed a payment. Runs in the transaction that holds
     * the order and payment locks.
     *
     * @return array{issued: bool, refund: ?Refund, order: Order}
     */
    private function onPaid(Order $order, Payment $payment): array
    {
        $open = in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::Expired], true);
        // A cancelled or completed event takes no payments any more.
        $eventOpen = $open && Event::query()->withoutGlobalScope('tenant')->whereKey($order->event_id)->first()?->status->isFinal() === false;
        // Reclaim covers the normal case (reservation still held) and a
        // payment that completed after the reservation ran out.
        $accept = $eventOpen && $this->reservations->reclaim($order->reservation_id);

        if ($accept) {
            $reason = $order->status === OrderStatus::Expired ? 'payment_after_expiry' : 'payment_confirmed';
            $this->history->transition($order, OrderStatus::Paid, $reason, attributes: [
                'paid_at' => Carbon::now(),
                'accepted_payment_id' => $payment->id,
                'expired_at' => null,
            ]);
            $issued = $this->issuer->issue($order);
            Log::info('order.paid', ['organization_id' => $order->organization_id, 'order' => $order->public_id, 'tickets_issued' => $issued]);

            return ['issued' => true, 'refund' => null, 'order' => $order];
        }

        $reason = match ($order->status) {
            OrderStatus::PendingPayment, OrderStatus::Expired => $eventOpen ? 'sold_out_after_expiry' : 'event_closed',
            OrderStatus::Cancelled => 'order_cancelled',
            default => 'duplicate_payment',
        };
        if ($order->status === OrderStatus::PendingPayment) {
            $this->history->transition($order, OrderStatus::Expired, $reason, attributes: ['expired_at' => Carbon::now()]);
        }

        return ['issued' => false, 'refund' => $this->refunds->createUnallocated($order, $payment, $reason), 'order' => $order];
    }

    private function markCreationFailed(Payment $payment, string $code): void
    {
        $this->transactions->run(function () use ($payment, $code): void {
            $this->locks->order($payment->order_id);
            $locked = $this->locks->payment($payment->id);
            if ($locked->status === PaymentStatus::Created) {
                $locked->forceFill(['status' => PaymentStatus::CreationFailed, 'failure_code' => mb_substr($code, 0, 60), 'failed_at' => Carbon::now()])->save();
                Log::warning('payment.creation_failed', ['organization_id' => $locked->organization_id, 'payment' => $locked->public_id, 'code' => $code]);
            }
        });
    }
}
