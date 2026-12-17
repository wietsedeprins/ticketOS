<?php

declare(strict_types=1);

namespace App\Domain\Orders\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Data\RefundInput;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\Services\OrderCancellation;
use App\Domain\Payments\Services\RefundService;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;

/** Organizer actions on orders, each audited with the acting member. */
final class OrderAdministration
{
    public function __construct(
        private readonly RefundService $refunds,
        private readonly OrderCancellation $cancellation,
        private readonly OrderNotifier $notifier,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<string>|null  $ticketIds
     * @return array{refund: Refund, replayed: bool}
     */
    public function refund(TenantContext $context, Order $order, string $idempotencyKey, ?array $ticketIds, ?int $amountMinor, ?string $reason): array
    {
        $result = $this->refunds->request($order, new RefundInput($idempotencyKey, $ticketIds, $amountMinor, $reason, $context->actorType(), $context->user()?->id));

        if (! $result['replayed']) {
            $this->audit->record(AuditEntry::inTenant($context, 'order.refund_requested', 'order', $order->public_id, after: [
                'refund' => $result['refund']->public_id,
                'amount_minor' => $result['refund']->amount_minor,
                'tickets' => $ticketIds === null ? null : count($ticketIds),
            ], reason: $reason));
        }

        return $result;
    }

    public function cancel(TenantContext $context, Order $order, ?string $reason): Order
    {
        $before = $order->status->value;
        $order = $this->cancellation->cancel($order, $reason, $context->actorType(), $context->user()?->id);
        if ($before !== $order->status->value) {
            $this->audit->record(AuditEntry::inTenant($context, 'order.cancelled', 'order', $order->public_id, ['status' => $before], ['status' => $order->status->value], $reason));
        }

        return $order;
    }

    public function resendConfirmation(TenantContext $context, Order $order): void
    {
        if (! $order->status->isPaid()) {
            throw new ApiException('order_not_paid', __('payments.order_not_payable'), 409);
        }
        $this->notifier->confirmed($order);
        $this->audit->record(AuditEntry::inTenant($context, 'order.confirmation_resent', 'order', $order->public_id));
    }

    public function retryRefund(TenantContext $context, Refund $refund): Refund
    {
        $refund = $this->refunds->retry($refund);
        $this->audit->record(AuditEntry::inTenant($context, 'refund.retried', 'refund', $refund->public_id));

        return $refund;
    }
}
