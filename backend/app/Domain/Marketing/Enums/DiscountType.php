<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Enums;

/**
 * percentage: discount_value in basis points (1000 = 10 %), applied per
 * line and rounded half up to the minor unit.
 * fixed_per_ticket: discount_value in minor units off every ticket, never
 * below zero.
 */
enum DiscountType: string
{
    case Percentage = 'percentage';
    case FixedPerTicket = 'fixed_per_ticket';
}
