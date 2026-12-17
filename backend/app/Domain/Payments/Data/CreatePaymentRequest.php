<?php

declare(strict_types=1);

namespace App\Domain\Payments\Data;

use Illuminate\Support\Carbon;

final readonly class CreatePaymentRequest
{
    public function __construct(
        public int $amountMinor,
        public string $currency,
        public string $description,
        public string $redirectUrl,
        public string $webhookUrl,
        // Our payment public ID: lets us match a provider payment even
        // before its reference was stored locally.
        public string $merchantReference,
        public Carbon $expiresAt,
        public string $locale,
    ) {}
}
