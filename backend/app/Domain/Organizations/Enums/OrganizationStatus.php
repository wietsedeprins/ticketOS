<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Enums;

/**
 * pending: registered, can be configured by its members, not yet activated
 * by the platform (sales features in later sprints require active).
 * suspended/closed: members lose all access; only platform staff (support
 * mode) can still see the organization.
 */
enum OrganizationStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Closed = 'closed';

    public function allowsMemberAccess(): bool
    {
        return $this === self::Pending || $this === self::Active;
    }
}
