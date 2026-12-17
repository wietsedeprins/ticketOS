<?php

declare(strict_types=1);

namespace App\Domain\Payments\Data;

use App\Domain\Audit\ActorType;

/**
 * A refund request. Exactly one way of sizing it:
 *  - ticketIds: those tickets, each at its share of its order line;
 *  - amountMinor: a goodwill amount, tickets stay valid;
 *  - neither: everything still refundable, all active tickets.
 */
final readonly class RefundInput
{
    /**
     * @param  list<string>|null  $ticketIds  ticket public IDs
     */
    public function __construct(
        public string $idempotencyKey,
        public ?array $ticketIds,
        public ?int $amountMinor,
        public ?string $reason,
        public ActorType $actorType,
        public ?int $userId,
    ) {}

    public function hash(int $orderId): string
    {
        $tickets = $this->ticketIds;
        if ($tickets !== null) {
            sort($tickets);
        }

        return hash('sha256', (string) json_encode([$orderId, $tickets, $this->amountMinor, $this->reason]));
    }
}
