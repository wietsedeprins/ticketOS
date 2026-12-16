<?php

declare(strict_types=1);

namespace App\Domain\Orders\Data;

use App\Domain\Customers\Models\Customer;
use App\Domain\Events\Models\Event;
use App\Domain\Ticketing\Models\SalesChannel;

/**
 * A validated storefront checkout. Prices, fees and taxes are deliberately
 * absent: the server computes them (CLAUDE.md §4, §15).
 */
final readonly class CheckoutRequest
{
    /**
     * @param  array<string, int>  $items  ticket type public ID => quantity
     * @param  array{email: string, first_name: string, last_name: string}  $buyer
     */
    public function __construct(
        public Event $event,
        public SalesChannel $channel,
        public array $items,
        public array $buyer,
        public string $locale,
        public bool $organizerMarketingOptIn,
        public string $idempotencyKey,
        public ?string $promotionCode = null,
        public ?string $accessCode = null,
    ) {}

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
            'email' => Customer::normalizeEmail($this->buyer['email']),
            'name' => [trim($this->buyer['first_name']), trim($this->buyer['last_name'])],
            'locale' => $this->locale,
            'opt_in' => $this->organizerMarketingOptIn,
        ]));
    }
}
