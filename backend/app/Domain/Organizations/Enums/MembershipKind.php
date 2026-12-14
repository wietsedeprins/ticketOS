<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Enums;

/**
 * Staff are employees/volunteers of the organizer. Partners and external
 * ticket sellers are third parties: they can never receive permissions that
 * are marked staff_only (member management, finance, API keys, exports...).
 */
enum MembershipKind: string
{
    case Staff = 'staff';
    case Partner = 'partner';
    case ExternalSeller = 'external_seller';

    public function isStaff(): bool
    {
        return $this === self::Staff;
    }
}
