<?php

declare(strict_types=1);

namespace App\Domain\Orders\Enums;

/**
 * Order state machine (ADR-0013 §5).
 *
 * pending_payment → paid → partially_refunded → refunded
 * pending_payment → expired | cancelled
 * paid → cancelled (organizer cancel = full refund of every ticket)
 *
 * A payment confirmed after expiry or cancellation does not resurrect the
 * order blindly: OrderPayments re-claims stock or refunds automatically.
 */
enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function isPaid(): bool
    {
        return in_array($this, [self::Paid, self::PartiallyRefunded], true);
    }

    public function isOpen(): bool
    {
        return $this === self::PendingPayment;
    }
}
