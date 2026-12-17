<?php

declare(strict_types=1);

namespace App\Domain\Payments\Enums;

enum RefundStatus: string
{
    case Requested = 'requested';
    case Processing = 'processing';
    case Refunded = 'refunded';
    case Failed = 'failed';

    public function isFinal(): bool
    {
        return $this === self::Refunded || $this === self::Failed;
    }
}
