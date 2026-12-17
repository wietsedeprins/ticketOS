<?php

declare(strict_types=1);

namespace App\Domain\Payments\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Services\OrderHistory;
use App\Domain\Orders\Services\OrderLocks;
use App\Domain\Payments\Data\ProviderRefund;
use App\Domain\Payments\Data\RefundInput;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Enums\RefundStatus;
use App\Domain\Payments\Exceptions\ProviderRejected;
use App\Domain\Payments\Exceptions\ProviderUnavailable;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Tickets\Enums\TicketStatus;
use App\Domain\Tickets\Models\Ticket;
use App\Domain\Tickets\Models\TicketStatusHistory;
use App\Support\Database\RowLockingTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Refund lifecycle (ADR-0013 §6):
 *
 *   requested --provider accepts--> processing --webhook/sync--> refunded
 *        \                              \
 *         `-- provider rejects --------> failed  (retry: back to requested)
 *
 * At request time, inside one transaction: the amount is reserved on the
 * payment with a conditional UPDATE (no read-then-write race, no refund
 * beyond what was paid, even under concurrency), the refunded tickets are
 * marked refunded and their QR tokens revoked, and their stock returns.
 * The provider call happens after commit; the provider's confirmation is
 * what moves money totals on the order.
 */
final class RefundService
{
    public function __construct(
        private readonly PaymentProviders $providers,
        private readonly ReservationService $reservations,
        private readonly OrderHistory $history,
        private readonly OrderLocks $locks,
        private readonly RowLockingTransaction $transactions,
    ) {}

    /** @return array{refund: Refund, replayed: bool} */
    public function request(Order $order, RefundInput $input): array
    {
        $hash = $input->hash($order->id);
        $existing = $this->findByKey($order->organization_id, $input->idempotencyKey);
        if ($existing !== null) {
            return ['refund' => $this->replay($existing, $hash), 'replayed' => true];
        }

        try {
            $refund = $this->transactions->run(fn (): Refund => $this->requestLocked($order->id, $input, $hash));
        } catch (UniqueConstraintViolationException $e) {
            $existing = $this->findByKey($order->organization_id, $input->idempotencyKey) ?? throw $e;

            return ['refund' => $this->replay($existing, $hash), 'replayed' => true];
        }

        Log::info('refund.requested', ['organization_id' => $refund->organization_id, 'refund' => $refund->public_id, 'amount_minor' => $refund->amount_minor]);
        $this->submit($refund);

        return ['refund' => $refund->refresh(), 'replayed' => false];
    }

    /**
     * Inside the caller's transaction, with the order locked: refunds what is
     * left of the accepted payment and all active tickets (order cancel).
     */
    public function requestRemainderLocked(Order $order, string $idempotencyKey, string $reason, ActorType $actor, ?int $userId): ?Refund
    {
        $existing = $this->findByKey($order->organization_id, $idempotencyKey);
        if ($existing !== null) {
            return $existing;
        }
        $input = new RefundInput($idempotencyKey, null, null, $reason, $actor, $userId);

        return $this->createLocked($order, $input, $input->hash($order->id), allowEmpty: true);
    }

    /**
     * Inside the caller's transaction, with order and payment locked: gives
     * back a payment the order could not accept (duplicate payment, paid
     * after the order expired without stock left, paid after cancel).
     */
    public function createUnallocated(Order $order, Payment $payment, string $reason): ?Refund
    {
        $key = 'auto:'.$payment->public_id;
        $existing = $this->findByKey($order->organization_id, $key);
        if ($existing !== null) {
            return $existing;
        }

        $amount = $payment->amount_minor - $payment->refunded_minor;
        if ($amount < 1 || ! $this->reserveOnPayment($payment->id, $amount)) {
            return null;
        }

        $refund = $this->newRefund($order, $payment, Refund::KIND_UNALLOCATED, $amount, $key, hash('sha256', $key), $reason, ActorType::System, null);
        Log::warning('refund.unallocated_payment', ['organization_id' => $order->organization_id, 'order' => $order->public_id, 'payment' => $payment->public_id, 'reason' => $reason]);

        return $refund;
    }

    /** Sends a requested refund to the provider. Never inside a transaction. */
    public function submit(Refund $refund): void
    {
        $refund = Refund::query()->withoutGlobalScope('tenant')->with('payment.account')->findOrFail($refund->id);
        if ($refund->status !== RefundStatus::Requested) {
            return;
        }
        $payment = $refund->payment;

        try {
            $result = $this->providers->get($payment->account->provider)->createRefund(
                $payment->account,
                (string) $payment->provider_payment_ref,
                $refund->amount_minor,
                $refund->currency,
                // Our refund ID: the provider creates one refund per reference.
                $refund->public_id,
            );
        } catch (ProviderUnavailable $e) {
            Log::warning('refund.provider_unavailable', ['refund' => $refund->public_id]);

            return; // stays requested; ticketos:refunds-sync retries it
        } catch (ProviderRejected $e) {
            $this->fail($refund, $e->reason);

            return;
        }

        $this->applyProviderRefund($refund, $result);
    }

    public function applyProviderRefund(Refund $refund, ProviderRefund $state): void
    {
        if ($state->merchantReference !== $refund->public_id || $state->amountMinor !== $refund->amount_minor) {
            Log::error('refund.provider_mismatch', ['refund' => $refund->public_id]);

            return;
        }

        $this->transactions->run(function () use ($refund, $state): void {
            $order = $this->locks->order($refund->order_id);
            $this->locks->payment($refund->payment_id);
            $locked = $this->locks->refund($refund->id);

            if ($locked->status->isFinal()) {
                return;
            }
            if ($locked->provider_refund_ref === null) {
                $locked->provider_refund_ref = $state->ref;
            } elseif ($locked->provider_refund_ref !== $state->ref) {
                Log::error('refund.provider_ref_mismatch', ['refund' => $locked->public_id]);

                return;
            }

            match ($state->status) {
                RefundStatus::Refunded => $this->completeLocked($order, $locked),
                RefundStatus::Failed => $this->failLocked($locked, 'provider_failed'),
                default => $locked->forceFill(['status' => RefundStatus::Processing])->save(),
            };
        });
    }

    /** Puts a failed refund back in the queue; same provider reference. */
    public function retry(Refund $refund): Refund
    {
        $this->transactions->run(function () use ($refund): void {
            $this->locks->order($refund->order_id);
            $this->locks->payment($refund->payment_id);
            $locked = $this->locks->refund($refund->id);
            if ($locked->status !== RefundStatus::Failed) {
                throw PaymentErrors::refundNotRetryable($locked->status->value);
            }
            if (! $this->reserveOnPayment($locked->payment_id, $locked->amount_minor)) {
                throw PaymentErrors::refundExceedsBalance(0);
            }
            $locked->forceFill(['status' => RefundStatus::Requested, 'failure_code' => null, 'failed_at' => null])->save();
        });

        $this->submit($refund);

        return $refund->refresh();
    }

    /**
     * Resends requested refunds whose provider call did not go through and
     * asks the provider about refunds without a final webhook.
     */
    public function syncDue(): int
    {
        $before = Carbon::now()->subSeconds((int) config('ticketos.payments.sync_after_seconds'));
        $refunds = Refund::query()->withoutGlobalScope('tenant')
            ->whereIn('status', [RefundStatus::Requested, RefundStatus::Processing])
            ->where('updated_at', '<=', $before)
            ->orderBy('id')
            ->limit((int) config('ticketos.payments.sync_batch_size'))
            ->get();

        foreach ($refunds as $refund) {
            $refund->status === RefundStatus::Requested ? $this->submit($refund) : $this->sync($refund);
        }

        return $refunds->count();
    }

    public function sync(Refund $refund): void
    {
        $refund->loadMissing('payment.account');
        if ($refund->provider_refund_ref === null) {
            return;
        }

        try {
            $state = $this->providers->get($refund->payment->account->provider)
                ->retrieveRefund($refund->payment->account, (string) $refund->payment->provider_payment_ref, $refund->provider_refund_ref);
        } catch (ProviderUnavailable|ProviderRejected $e) {
            Log::warning('refund.sync_failed', ['refund' => $refund->public_id]);
            $refund->touch();

            return;
        }

        $this->applyProviderRefund($refund, $state);
    }

    private function requestLocked(int $orderId, RefundInput $input, string $hash): Refund
    {
        $order = $this->locks->order($orderId);

        return $this->createLocked($order, $input, $hash, allowEmpty: false)
            ?? throw PaymentErrors::refundExceedsBalance(0);
    }

    private function createLocked(Order $order, RefundInput $input, string $hash, bool $allowEmpty): ?Refund
    {
        if (! in_array($order->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true) || $order->accepted_payment_id === null) {
            throw PaymentErrors::notRefundable();
        }

        $payment = $this->locks->payment($order->accepted_payment_id);
        if ($payment->status !== PaymentStatus::Paid) {
            throw PaymentErrors::notRefundable();
        }

        $tickets = $this->ticketsFor($order, $input);
        $amount = match (true) {
            $input->ticketIds !== null => $this->ticketsValue($tickets),
            $input->amountMinor !== null => $input->amountMinor,
            default => $payment->amount_minor - $payment->refunded_minor,
        };

        if ($amount < 1) {
            if ($allowEmpty) {
                $this->refundTickets($order, $tickets, null, $input);

                return null;
            }

            throw PaymentErrors::refundExceedsBalance($payment->refundable());
        }
        if (! $this->reserveOnPayment($payment->id, $amount)) {
            throw PaymentErrors::refundExceedsBalance($payment->refundable());
        }

        $refund = $this->newRefund($order, $payment, Refund::KIND_ORDER, $amount, $input->idempotencyKey, $hash, $input->reason, $input->actorType, $input->userId);
        $this->refundTickets($order, $tickets, $refund, $input);

        return $refund;
    }

    /** @return Collection<int, Ticket> */
    private function ticketsFor(Order $order, RefundInput $input): Collection
    {
        if ($input->amountMinor !== null && $input->ticketIds === null) {
            return new Collection;
        }

        $query = Ticket::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->orderBy('id')->lockForUpdate();
        if ($input->ticketIds === null) {
            return $query->where('status', TicketStatus::Active)->get();
        }

        $tickets = $query->whereIn('public_id', array_values(array_unique($input->ticketIds)))->get();
        foreach (array_unique($input->ticketIds) as $id) {
            $ticket = $tickets->firstWhere('public_id', $id);
            if ($ticket === null || $ticket->status !== TicketStatus::Active) {
                throw PaymentErrors::ticketNotRefundable((string) $id);
            }
        }

        return $tickets;
    }

    /** @param Collection<int, Ticket> $tickets */
    private function ticketsValue(Collection $tickets): int
    {
        $items = OrderItem::query()->whereIn('id', $tickets->pluck('order_item_id')->unique())->get()->keyBy('id');

        return (int) $tickets->sum(fn (Ticket $t): int => $items[$t->order_item_id]->ticketShare($t->sequence));
    }

    /** @param Collection<int, Ticket> $tickets */
    private function refundTickets(Order $order, Collection $tickets, ?Refund $refund, RefundInput $input): void
    {
        if ($tickets->isEmpty()) {
            return;
        }
        $now = Carbon::now();
        $ids = $tickets->pluck('id')->all();

        Ticket::query()->withoutGlobalScope('tenant')->whereIn('id', $ids)->update(['status' => TicketStatus::Refunded, 'refunded_at' => $now, 'updated_at' => $now]);
        // The QR code stops working as soon as the refund is requested.
        DB::table('ticket_tokens')->whereIn('ticket_id', $ids)->whereNull('revoked_at')->update(['revoked_at' => $now, 'updated_at' => $now]);

        foreach ($tickets as $ticket) {
            $entry = new TicketStatusHistory;
            $entry->forceFill([
                'ticket_id' => $ticket->id,
                'from_status' => TicketStatus::Active->value,
                'to_status' => TicketStatus::Refunded->value,
                'reason' => 'refund_requested',
                'actor_type' => $input->actorType->value,
                'actor_user_id' => $input->userId,
            ])->save();
            if ($refund !== null) {
                DB::table('refund_tickets')->insert(['refund_id' => $refund->id, 'ticket_id' => $ticket->id]);
            }
        }

        if (config('ticketos.commerce.return_stock_on_refund')) {
            $this->reservations->returnSold($tickets->countBy('ticket_type_id')->map(fn ($n): int => (int) $n)->all());
        }
    }

    /** Conditional: never more refunded than paid, also under concurrency. */
    private function reserveOnPayment(int $paymentId, int $amount): bool
    {
        return DB::table('payments')->where('id', $paymentId)->where('status', PaymentStatus::Paid->value)
            ->whereRaw('refunded_minor + ? <= amount_minor', [$amount])
            ->update(['refunded_minor' => DB::raw('refunded_minor + '.$amount), 'updated_at' => Carbon::now()]) === 1;
    }

    private function newRefund(Order $order, Payment $payment, string $kind, int $amount, string $key, string $hash, ?string $reason, ActorType $actor, ?int $userId): Refund
    {
        $refund = new Refund;
        $refund->forceFill([
            'organization_id' => $order->organization_id,
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'kind' => $kind,
            'amount_minor' => $amount,
            'currency' => $payment->currency,
            'reason' => $reason === null ? null : mb_substr($reason, 0, 200),
            'status' => RefundStatus::Requested,
            'idempotency_key' => $key,
            'request_hash' => $hash,
            'actor_type' => $actor->value,
            'requested_by_user_id' => $userId,
        ])->save();

        return $refund;
    }

    private function completeLocked(Order $order, Refund $refund): void
    {
        $now = Carbon::now();
        $refund->forceFill(['status' => RefundStatus::Refunded, 'completed_at' => $now])->save();
        Log::info('refund.completed', ['organization_id' => $refund->organization_id, 'refund' => $refund->public_id]);

        if ($refund->kind !== Refund::KIND_ORDER) {
            return;
        }

        $refunded = $order->refunded_minor + $refund->amount_minor;
        $full = $refunded >= $order->total_minor;
        $attributes = ['refunded_minor' => $refunded, 'refunded_at' => $full ? $now : $order->refunded_at];

        if ($order->status === OrderStatus::Cancelled) {
            $order->forceFill($attributes)->save();

            return;
        }
        $target = $full ? OrderStatus::Refunded : OrderStatus::PartiallyRefunded;
        if ($order->status === $target) {
            $order->forceFill($attributes)->save();

            return;
        }
        $this->history->transition($order, $target, 'refund_completed', ActorType::System, null, $attributes);
    }

    private function fail(Refund $refund, string $code): void
    {
        $this->transactions->run(function () use ($refund, $code): void {
            $this->locks->order($refund->order_id);
            $this->locks->payment($refund->payment_id);
            $locked = $this->locks->refund($refund->id);
            if (! $locked->status->isFinal()) {
                $this->failLocked($locked, $code);
            }
        });
    }

    private function failLocked(Refund $refund, string $code): void
    {
        $refund->forceFill(['status' => RefundStatus::Failed, 'failure_code' => mb_substr($code, 0, 60), 'failed_at' => Carbon::now()])->save();
        // Give the reserved amount back so a retry (or another refund) can use it.
        DB::table('payments')->where('id', $refund->payment_id)->where('refunded_minor', '>=', $refund->amount_minor)
            ->update(['refunded_minor' => DB::raw('refunded_minor - '.$refund->amount_minor), 'updated_at' => Carbon::now()]);
        Log::warning('refund.failed', ['organization_id' => $refund->organization_id, 'refund' => $refund->public_id, 'code' => $code]);
    }

    private function findByKey(int $organizationId, string $key): ?Refund
    {
        return Refund::query()->withoutGlobalScope('tenant')->where('organization_id', $organizationId)->where('idempotency_key', $key)->first();
    }

    private function replay(Refund $refund, string $hash): Refund
    {
        if (! hash_equals($refund->request_hash, $hash)) {
            throw PaymentErrors::idempotencyConflict();
        }

        return $refund;
    }
}
