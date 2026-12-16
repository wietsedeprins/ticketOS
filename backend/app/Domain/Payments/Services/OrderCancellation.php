<?php

declare(strict_types=1);

namespace App\Domain\Payments\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Inventory\Enums\ReservationStatus;
use App\Domain\Inventory\Models\Reservation;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderHistory;
use App\Domain\Orders\Services\OrderLocks;
use App\Domain\Payments\Models\Refund;
use App\Support\Database\RowLockingTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Cancels an order (ADR-0013 §6):
 *  - pending payment: the order closes, its stock is released and open
 *    provider payments are cancelled; a payment that still succeeds later
 *    is refunded automatically (OrderPayments::onPaid);
 *  - paid: all remaining tickets are refunded and revoked, everything still
 *    paid is refunded, and the order is closed as cancelled.
 * Repeating a cancel is a no-op.
 */
final class OrderCancellation
{
    public function __construct(
        private readonly OrderPayments $payments,
        private readonly RefundService $refunds,
        private readonly ReservationService $reservations,
        private readonly OrderHistory $history,
        private readonly OrderLocks $locks,
        private readonly RowLockingTransaction $transactions,
    ) {}

    public function cancel(Order $order, ?string $reason, ActorType $actor, ?int $userId): Order
    {
        /** @var array{refund: ?Refund, wasPending: bool, changed: bool} $outcome */
        $outcome = $this->transactions->run(function () use ($order, $reason, $actor, $userId): array {
            $locked = $this->locks->order($order->id);

            return match ($locked->status) {
                OrderStatus::Cancelled => ['refund' => null, 'wasPending' => false, 'changed' => false],
                OrderStatus::PendingPayment => $this->cancelPending($locked, $actor, $userId),
                OrderStatus::Paid, OrderStatus::PartiallyRefunded => $this->cancelPaid($locked, $reason, $actor, $userId),
                default => throw PaymentErrors::orderNotCancellable($locked->status->value),
            };
        });

        if ($outcome['changed']) {
            Log::info('order.cancelled', ['organization_id' => $order->organization_id, 'order' => $order->public_id]);
        }
        if ($outcome['wasPending']) {
            $this->payments->cancelInProgress($order);
        }
        if ($outcome['refund'] !== null) {
            $this->refunds->submit($outcome['refund']);
        }

        return $order->refresh();
    }

    /** @return array{refund: null, wasPending: bool, changed: bool} */
    private function cancelPending(Order $order, ActorType $actor, ?int $userId): array
    {
        $this->history->transition($order, OrderStatus::Cancelled, 'cancelled', $actor, $userId, ['cancelled_at' => Carbon::now()]);

        $reservation = Reservation::query()->withoutGlobalScope('tenant')->findOrFail($order->reservation_id);
        if ($reservation->status === ReservationStatus::Active) {
            $this->reservations->release($reservation);
        }

        return ['refund' => null, 'wasPending' => true, 'changed' => true];
    }

    /** @return array{refund: ?Refund, wasPending: bool, changed: bool} */
    private function cancelPaid(Order $order, ?string $reason, ActorType $actor, ?int $userId): array
    {
        $refund = $this->refunds->requestRemainderLocked($order, 'cancel:'.$order->public_id, $reason ?? 'order_cancelled', $actor, $userId);
        $this->history->transition($order, OrderStatus::Cancelled, 'cancelled', $actor, $userId, ['cancelled_at' => Carbon::now()]);

        return ['refund' => $refund, 'wasPending' => false, 'changed' => true];
    }
}
