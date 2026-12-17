<?php

declare(strict_types=1);

namespace App\Domain\Payments\Data;

use App\Domain\Payments\Enums\PaymentStatus;

final readonly class ProviderPayment
{
    public function __construct(
        public string $ref,
        public PaymentStatus $status,
        public int $amountMinor,
        public string $currency,
        public string $merchantReference,
        public ?string $checkoutUrl = null,
    ) {}
}
