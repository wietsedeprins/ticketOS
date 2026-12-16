<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Services;

use App\Domain\Marketing\Enums\DiscountType;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Ticketing\Models\TicketPriceRule;
use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Server-side prices. Clients never send prices: every amount is derived
 * here from the ticket type, its price rules and an optional promotion.
 * Integer minor units only; percentage discounts round half up per line.
 */
final class PriceCalculator
{
    /**
     * The unit price at a moment: the active price rule with the highest
     * priority (newest rule wins a tie), else the base price.
     *
     * @param  Collection<int, TicketPriceRule>  $rules
     * @return array{price_minor: int, price_rule_id: int|null}
     */
    public function unitPrice(TicketType $ticketType, Collection $rules, Carbon $at): array
    {
        $rule = $rules
            ->filter(static fn (TicketPriceRule $r): bool => $r->ticket_type_id === $ticketType->id && $r->appliesAt($at))
            ->sortBy([['priority', 'desc'], ['id', 'desc']])
            ->first();

        return $rule === null
            ? ['price_minor' => $ticketType->price_minor, 'price_rule_id' => null]
            : ['price_minor' => $rule->price_minor, 'price_rule_id' => $rule->id];
    }

    /** Discount for one line; never more than the line subtotal. */
    public function lineDiscount(int $unitPriceMinor, int $quantity, ?Promotion $promotion): int
    {
        if ($promotion === null || $unitPriceMinor === 0) {
            return 0;
        }

        $subtotal = $unitPriceMinor * $quantity;

        $discount = match ($promotion->discount_type) {
            // Round half up: (x * bp + 5000) div 10000.
            DiscountType::Percentage => intdiv($subtotal * $promotion->discount_value + 5000, 10000),
            DiscountType::FixedPerTicket => min($promotion->discount_value, $unitPriceMinor) * $quantity,
        };

        return min($discount, $subtotal);
    }
}
