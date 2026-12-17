<?php

declare(strict_types=1);

namespace App\Domain\Orders\Data;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;

final readonly class CheckoutResult
{
    public function __construct(
        public Order $order,
        #[\SensitiveParameter] public string $accessToken,
        public ?Payment $payment,
        public bool $replayed,
        // Set when the order exists but the provider could not start the
        // payment; the buyer retries via POST /storefront/orders/{id}/payments.
        public ?string $paymentError = null,
    ) {}
}
