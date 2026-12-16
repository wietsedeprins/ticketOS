<?php

declare(strict_types=1);

namespace App\Domain\Payments\Data;

use App\Domain\Payments\Enums\RefundStatus;

final readonly class ProviderRefund
{
    public function __construct(
        public string $ref,
        public string $paymentRef,
        public RefundStatus $status,
        public int $amountMinor,
        public string $merchantReference,
    ) {}
}
