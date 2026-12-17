<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;

/**
 * Integer minor-unit arithmetic (CLAUDE.md §7: never floats). Rounding is
 * half up, the convention also used for promotion discounts (ADR-0012).
 */
final class Money
{
    /** round_half_up(amount × bp / 10 000) */
    public static function percentage(int $amountMinor, int $basisPoints): int
    {
        self::assertNonNegative($amountMinor, $basisPoints);

        return intdiv($amountMinor * $basisPoints * 2 + 10_000, 20_000);
    }

    /**
     * Tax contained in a gross amount: round_half_up(gross × bp / (10 000 + bp)).
     * Prices in TicketOS are gross (ADR-0012 §3).
     */
    public static function includedTax(int $grossMinor, int $basisPoints): int
    {
        self::assertNonNegative($grossMinor, $basisPoints);
        $divisor = 10_000 + $basisPoints;

        return intdiv($grossMinor * $basisPoints * 2 + $divisor, 2 * $divisor);
    }

    private static function assertNonNegative(int ...$values): void
    {
        foreach ($values as $value) {
            if ($value < 0) {
                throw new InvalidArgumentException('Amounts and rates must not be negative.');
            }
        }
    }
}
