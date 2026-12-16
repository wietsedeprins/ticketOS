<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Enums;

/**
 * Ticket categories from PRD §4.3. The category drives validation rules
 * (see TicketTypeRules) and reporting; selling behaviour comes from the
 * ticket type's explicit settings (price rules, sales window, zones,
 * validity, access code, admits).
 */
enum TicketCategory: string
{
    case Standard = 'standard';
    case EarlyBird = 'early_bird';
    case Regular = 'regular';
    case LateBird = 'late_bird';
    case Vip = 'vip';
    case Backstage = 'backstage';
    case Premium = 'premium';
    case Group = 'group';
    case Combi = 'combi';
    case Day = 'day';
    case Weekend = 'weekend';
    case Season = 'season';
    case Subscription = 'subscription';
    case FreeRegistration = 'free_registration';
    case Presale = 'presale';
    case Membership = 'membership';

    /** Categories whose tickets are only valid within an explicit window. */
    public function requiresValidityWindow(): bool
    {
        return in_array($this, [self::Day, self::Weekend, self::Season, self::Subscription], true);
    }

    /** Categories only sold to buyers who know an access code. */
    public function requiresAccessCode(): bool
    {
        return $this === self::Membership;
    }
}
