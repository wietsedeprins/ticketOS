<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

/**
 * Local mirror of the provider's payment status (ADR-0013 §6).
 *
 * The provider is the source of truth; the local status only moves forward
 * (rank), so a delayed "open" notification can never undo "paid". "paid"
 * wins over every other status: if the provider took the money, TicketOS
 * must account for it, even after it gave up on the payment locally.
 */
enum PaymentStatus: string
{
    case Created = 'created';
    case CreationFailed = 'creation_failed';
    case Open = 'open';
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Canceled = 'canceled';
    case Expired = 'expired';

    public function rank(): int
    {
        return match ($this) {
            self::Created => 0,
            self::Open => 1,
            self::Pending => 2,
            self::CreationFailed, self::Failed, self::Canceled, self::Expired => 3,
            self::Paid => 4,
        };
    }

    public function isFinal(): bool
    {
        return $this->rank() >= 3;
    }

    /** Still waiting for the buyer or the provider. */
    public function isInProgress(): bool
    {
        return in_array($this, [self::Created, self::Open, self::Pending], true);
    }

    /** @return list<string> */
    public static function inProgress(): array
    {
        return [self::Created->value, self::Open->value, self::Pending->value];
    }

    public function canMoveTo(self $next): bool
    {
        if ($next === $this) {
            return false;
        }

        return $next === self::Paid || ($this->rank() < 3 && $next->rank() > $this->rank());
    }
}
