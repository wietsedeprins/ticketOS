<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Enums;

enum MembershipStatus: string
{
    case Active = 'active';
    /** Temporarily blocked by the organization; can be reactivated. */
    case Suspended = 'suspended';
    /** Access withdrawn; the row is kept for audit history. */
    case Revoked = 'revoked';
}
