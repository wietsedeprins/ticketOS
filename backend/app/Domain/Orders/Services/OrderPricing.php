<?php

declare(strict_types=1);

namespace App\Domain\Orders\Services;

use App\Domain\Inventory\Models\Reservation;
use App\Domain\Inventory\Models\ReservationItem;
use App\Domain\Orders\Data\CommerceSettings;
use App\Support\Money\Money;

/**
 * Builds the order snapshot from a reservation (ADR-0013 §3).
 *
 * Ticket prices and promotion discounts come from the reservation, which
 * the inventory engine priced server-side. This adds the buyer service fee
 * and the tax contained in the gross amounts:
 *
 *   ticket_total = quantity × unit_price − discount
 *   service_fee  = ticket_total > 0 ? quantity × fixed_fee + round(ticket_total × fee_bp) : 0
 *   tax          = tax_in(ticket_total, ticket_rate) + tax_in(service_fee, fee_rate)
 *   line_total   = ticket_total + service_fee
 *
 * Free lines never carry a service fee, so a free registration stays free.
 */
final class OrderPricing
{
    /**
     * @return array{lines: list<array<string, int|string|null>>, subtotal: int, discount: int, service_fee: int, tax: int, total: int}
     */
    public function price(Reservation $reservation, CommerceSettings $settings): array
    {
        $lines = [];
        $totals = ['subtotal' => 0, 'discount' => 0, 'service_fee' => 0, 'tax' => 0, 'total' => 0];

        /** @var ReservationItem $item */
        foreach ($reservation->items->sortBy('id') as $item) {
            $ticketTotal = $item->unit_price_minor * $item->quantity - $item->discount_minor;
            $fee = $ticketTotal > 0
                ? $settings->serviceFeeFixedMinor * $item->quantity + Money::percentage($ticketTotal, $settings->serviceFeeRateBp)
                : 0;
            $tax = Money::includedTax($ticketTotal, $settings->ticketTaxRateBp) + Money::includedTax($fee, $settings->serviceFeeTaxRateBp);

            $lines[] = [
                'ticket_type_id' => $item->ticket_type_id,
                'price_rule_id' => $item->price_rule_id,
                'description_snapshot' => $item->description_snapshot,
                'category_snapshot' => $item->ticketType->category->value,
                'quantity' => $item->quantity,
                'admits' => $item->ticketType->admits,
                'unit_price_minor' => $item->unit_price_minor,
                'discount_minor' => $item->discount_minor,
                'service_fee_unit_minor' => $ticketTotal > 0 ? $settings->serviceFeeFixedMinor : 0,
                'service_fee_minor' => $fee,
                'tax_rate_bp' => $settings->ticketTaxRateBp,
                'service_fee_tax_rate_bp' => $settings->serviceFeeTaxRateBp,
                'tax_minor' => $tax,
                'line_total_minor' => $ticketTotal + $fee,
            ];

            $totals['subtotal'] += $item->unit_price_minor * $item->quantity;
            $totals['discount'] += $item->discount_minor;
            $totals['service_fee'] += $fee;
            $totals['tax'] += $tax;
            $totals['total'] += $ticketTotal + $fee;
        }

        return ['lines' => $lines, ...$totals];
    }
}
