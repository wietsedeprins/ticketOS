<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Data;

use App\Domain\Events\Models\Event;
use App\Domain\Ticketing\Models\SalesChannel;

/**
 * A validated reservation request. $items maps ticket type public IDs to
 * quantities. Prices are deliberately absent: they are computed server-side.
 */
final readonly class ReservationRequest
{
    /**
     * @param  array<string, int>  $items
     */
    public function __construct(
        public Event $event,
        public SalesChannel $channel,
        public array $items,
        public ReservationActor $actor,
        public string $idempotencyKey,
        public ?string $promotionCode = null,
        public ?string $accessCode = null,
    ) {}

    /**
     * Hash of everything that defines the request, including the actor:
     * the same key with another payload or by another actor is a conflict,
     * never a replay of someone else's reservation.
     */
    public function hash(): string
    {
        $items = $this->items;
        ksort($items);

        return hash('sha256', (string) json_encode([
            'event' => $this->event->id,
            'channel' => $this->channel->id,
            'items' => $items,
            'promotion' => $this->promotionCode === null ? null : mb_strtoupper(trim($this->promotionCode)),
            'access' => $this->accessCode === null ? null : hash('sha256', mb_strtoupper(trim($this->accessCode))),
            'actor' => $this->actor->fingerprint(),
        ]));
    }
}
