<?php

declare(strict_types=1);

namespace Tests\Unit\Catalog;

use App\Domain\Marketing\Enums\DiscountType;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Ticketing\Enums\ActiveStatus;
use App\Domain\Ticketing\Models\TicketPriceRule;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Ticketing\Services\PriceCalculator;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PriceCalculatorTest extends TestCase
{
    private PriceCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new PriceCalculator;
    }

    private function ticketType(int $price = 3000): TicketType
    {
        return (new TicketType)->forceFill(['id' => 7, 'price_minor' => $price]);
    }

    /** @param array<string, mixed> $attributes */
    private function rule(int $id, int $price, array $attributes = []): TicketPriceRule
    {
        return (new TicketPriceRule)->forceFill(['id' => $id, 'ticket_type_id' => 7, 'price_minor' => $price, 'priority' => 0, 'status' => ActiveStatus::Active, 'starts_at' => null, 'ends_at' => null, ...$attributes]);
    }

    private function promotion(DiscountType $type, int $value): Promotion
    {
        return (new Promotion)->forceFill(['discount_type' => $type, 'discount_value' => $value]);
    }

    public function test_base_price_without_rules(): void
    {
        $this->assertSame(['price_minor' => 3000, 'price_rule_id' => null], $this->calculator->unitPrice($this->ticketType(), collect(), Carbon::now()));
    }

    public function test_highest_priority_active_rule_in_window_wins(): void
    {
        $at = Carbon::parse('2027-03-01 12:00:00');
        $rules = collect([
            $this->rule(1, 2000, ['priority' => 10, 'ends_at' => Carbon::parse('2027-02-01')]),          // ended
            $this->rule(2, 2500, ['priority' => 5]),
            $this->rule(3, 2200, ['priority' => 8, 'status' => ActiveStatus::Inactive]),                  // inactive
            $this->rule(4, 2700, ['priority' => 5, 'starts_at' => Carbon::parse('2027-02-15')]),          // tie, newer
            $this->rule(5, 1000, ['priority' => 99, 'starts_at' => Carbon::parse('2027-04-01')]),         // not started
            $this->rule(6, 900, ['priority' => 99, 'ticket_type_id' => 8]),                               // other type
        ]);

        $this->assertSame(['price_minor' => 2700, 'price_rule_id' => 4], $this->calculator->unitPrice($this->ticketType(), $rules, $at));
    }

    public function test_window_end_is_exclusive(): void
    {
        $rules = collect([$this->rule(1, 2000, ['ends_at' => Carbon::parse('2027-03-01 00:00:00')])]);

        $this->assertSame(2000, $this->calculator->unitPrice($this->ticketType(), $rules, Carbon::parse('2027-02-28 23:59:59'))['price_minor']);
        $this->assertSame(3000, $this->calculator->unitPrice($this->ticketType(), $rules, Carbon::parse('2027-03-01 00:00:00'))['price_minor']);
    }

    /** @return iterable<string, array{int, int, int, int}> */
    public static function percentages(): iterable
    {
        yield 'exact' => [1000, 2, 1000, 200];          // 10 % of 2000
        yield 'half rounds up' => [1999, 3, 1250, 750];  // 749.625 → 750
        yield 'below half rounds down' => [101, 1, 1000, 10]; // 10.1 → 10
        yield 'exactly half rounds up' => [5, 1, 1000, 1];   // 0.5 → 1
        yield 'hundred percent' => [2500, 4, 10000, 10000];
    }

    #[DataProvider('percentages')]
    public function test_percentage_discount_rounds_half_up(int $unit, int $quantity, int $basisPoints, int $expected): void
    {
        $this->assertSame($expected, $this->calculator->lineDiscount($unit, $quantity, $this->promotion(DiscountType::Percentage, $basisPoints)));
    }

    public function test_fixed_discount_is_capped_at_the_unit_price(): void
    {
        $this->assertSame(600, $this->calculator->lineDiscount(1000, 3, $this->promotion(DiscountType::FixedPerTicket, 200)));
        $this->assertSame(1500, $this->calculator->lineDiscount(500, 3, $this->promotion(DiscountType::FixedPerTicket, 800)));
    }

    public function test_no_discount_without_promotion_or_on_free_tickets(): void
    {
        $this->assertSame(0, $this->calculator->lineDiscount(1000, 2, null));
        $this->assertSame(0, $this->calculator->lineDiscount(0, 2, $this->promotion(DiscountType::Percentage, 5000)));
    }
}
