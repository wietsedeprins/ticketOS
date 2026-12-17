<?php

declare(strict_types=1);

namespace Tests\Unit\Commerce;

use App\Domain\Inventory\Models\Reservation;
use App\Domain\Inventory\Models\ReservationItem;
use App\Domain\Orders\Data\CommerceSettings;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Services\OrderPricing;
use App\Domain\Payments\Enums\SettlementModel;
use App\Domain\Ticketing\Enums\TicketCategory;
use App\Domain\Ticketing\Models\TicketType;
use Tests\TestCase;

final class OrderPricingTest extends TestCase
{
    private function item(int $id, int $qty, int $unit, int $discount = 0, TicketCategory $category = TicketCategory::Standard): ReservationItem
    {
        $type = (new TicketType)->forceFill(['id' => $id, 'category' => $category, 'admits' => 1]);

        return (new ReservationItem)->forceFill([
            'id' => $id, 'ticket_type_id' => $id, 'price_rule_id' => null, 'description_snapshot' => 'Type '.$id,
            'quantity' => $qty, 'unit_price_minor' => $unit, 'discount_minor' => $discount,
        ])->setRelation('ticketType', $type);
    }

    /** @param list<ReservationItem> $items */
    private function reservation(array $items): Reservation
    {
        return (new Reservation)->setRelation('items', collect($items));
    }

    private function settings(int $fixed = 100, int $rate = 200, int $taxBp = 600, int $feeTaxBp = 2100): CommerceSettings
    {
        return new CommerceSettings(SettlementModel::Platform, $taxBp, $fixed, $rate, $feeTaxBp);
    }

    public function test_prices_lines_with_fee_discount_and_included_tax(): void
    {
        $result = (new OrderPricing)->price($this->reservation([$this->item(1, 2, 2500, 500)]), $this->settings());

        // ticket_total 4500; fee 2×100 + 2% of 4500 = 290; tax 6% in 4500 = 255, 21% in 290 = 50
        $this->assertSame(5000, $result['subtotal']);
        $this->assertSame(500, $result['discount']);
        $this->assertSame(290, $result['service_fee']);
        $this->assertSame(305, $result['tax']);
        $this->assertSame(4790, $result['total']);
        $this->assertSame(4790, $result['lines'][0]['line_total_minor']);
        $this->assertSame(100, $result['lines'][0]['service_fee_unit_minor']);
        $this->assertSame('standard', $result['lines'][0]['category_snapshot']);
    }

    public function test_free_line_carries_no_fee_or_tax(): void
    {
        $result = (new OrderPricing)->price($this->reservation([
            $this->item(1, 3, 0, 0, TicketCategory::FreeRegistration),
        ]), $this->settings());

        $this->assertSame(0, $result['total']);
        $this->assertSame(0, $result['service_fee']);
        $this->assertSame(0, $result['lines'][0]['service_fee_unit_minor']);
        $this->assertSame(0, $result['tax']);
    }

    public function test_fully_discounted_line_carries_no_fee(): void
    {
        $result = (new OrderPricing)->price($this->reservation([$this->item(1, 1, 1000, 1000)]), $this->settings());

        $this->assertSame(0, $result['total']);
        $this->assertSame(0, $result['service_fee']);
    }

    public function test_totals_are_the_sum_of_lines(): void
    {
        $result = (new OrderPricing)->price($this->reservation([
            $this->item(2, 1, 3333), $this->item(1, 3, 1999, 7),
        ]), $this->settings(fixed: 50, rate: 175));

        $this->assertSame([1, 2], array_column($result['lines'], 'ticket_type_id'), 'lines ordered by reservation item id');
        $this->assertSame($result['total'], array_sum(array_column($result['lines'], 'line_total_minor')));
        $this->assertSame($result['tax'], array_sum(array_column($result['lines'], 'tax_minor')));
        $this->assertSame($result['service_fee'], array_sum(array_column($result['lines'], 'service_fee_minor')));
    }

    public function test_ticket_shares_distribute_remainder_and_sum_to_line_total(): void
    {
        $item = (new OrderItem)->forceFill(['quantity' => 3, 'line_total_minor' => 1001]);

        $this->assertSame([334, 334, 333], [$item->ticketShare(1), $item->ticketShare(2), $item->ticketShare(3)]);
        $this->assertSame(1001, $item->ticketShare(1) + $item->ticketShare(2) + $item->ticketShare(3));
    }
}
