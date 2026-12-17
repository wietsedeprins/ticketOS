<?php

declare(strict_types=1);

namespace App\Domain\Payments\Data;

/**
 * What a verified webhook tells us: only that a resource changed. The new
 * state is always fetched from the provider (ADR-0013 §6), so the payload
 * itself is never trusted as proof of payment.
 */
final readonly class WebhookNotification
{
    public const PAYMENT = 'payment';

    public const REFUND = 'refund';

    public function __construct(
        public string $eventId,
        public string $resourceType,
        public string $resourceRef,
        public ?string $paymentRef,
    ) {}
}
