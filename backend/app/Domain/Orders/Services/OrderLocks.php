<?php

declare(strict_types=1);

namespace App\Domain\Orders\Services;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;

/**
 * Row locks of the order flow. Every transaction takes them in the same
 * order to avoid deadlocks (ADR-0013 §7):
 *
 *   order -> payment(s) -> refund -> reservation -> event -> inventory -> promotion
 *
 * Callers resolve tenant ownership before they get here; these lookups
 * bypass the tenant scope because jobs and webhooks have no tenant context.
 */
final class OrderLocks
{
    public function order(int $orderId): Order
    {
        /** @var Order */
        return Order::query()->withoutGlobalScope('tenant')->whereKey($orderId)->lockForUpdate()->firstOrFail();
    }

    public function payment(int $paymentId): Payment
    {
        /** @var Payment */
        return Payment::query()->withoutGlobalScope('tenant')->whereKey($paymentId)->lockForUpdate()->firstOrFail();
    }

    public function refund(int $refundId): Refund
    {
        /** @var Refund */
        return Refund::query()->withoutGlobalScope('tenant')->whereKey($refundId)->lockForUpdate()->firstOrFail();
    }
}
