<?php

declare(strict_types=1);

namespace Tests\Unit\Commerce;

use App\Support\Money\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    /** @return iterable<string, array{int, int, int}> */
    public static function percentages(): iterable
    {
        yield 'exact' => [10_000, 250, 250];
        yield 'half rounds up' => [10, 5_000, 5];       // 5.0
        yield 'just below half' => [149, 100, 1];       // 1.49
        yield 'exactly half' => [150, 100, 2];          // 1.50 → 2
        yield 'zero rate' => [12_345, 0, 0];
        yield 'zero amount' => [0, 250, 0];
        yield 'full' => [999, 10_000, 999];
    }

    #[DataProvider('percentages')]
    public function test_percentage_rounds_half_up(int $amount, int $bp, int $expected): void
    {
        $this->assertSame($expected, Money::percentage($amount, $bp));
    }

    /** @return iterable<string, array{int, int, int}> */
    public static function includedTaxes(): iterable
    {
        yield '6% in 10.60' => [1_060, 600, 60];
        yield '21% in 12.10' => [1_210, 2_100, 210];
        yield '21% in 25.00' => [2_500, 2_100, 434];    // 433.88 → 434
        yield '6% in 1.00' => [100, 600, 6];            // 5.66 → 6
        yield '0%' => [5_000, 0, 0];
        yield 'free' => [0, 2_100, 0];
    }

    #[DataProvider('includedTaxes')]
    public function test_included_tax_is_extracted_from_gross(int $gross, int $bp, int $expected): void
    {
        $this->assertSame($expected, Money::includedTax($gross, $bp));
    }

    public function test_negative_input_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::percentage(-1, 100);
    }

    public function test_negative_rate_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::includedTax(100, -1);
    }
}
