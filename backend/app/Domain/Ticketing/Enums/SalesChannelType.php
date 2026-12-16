<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Enums;

/**
 * Where a sale happens. All channel types sell from the same inventory
 * (PRD §3.2); the type decides which actors may use a channel:
 *   marketplace, organizer_store: the public storefront (Sprint 3);
 *   partner_api: API credentials with orders:create;
 *   pos: organization members with tickets.sell (box office).
 */
enum SalesChannelType: string
{
    case Marketplace = 'marketplace';
    case OrganizerStore = 'organizer_store';
    case PartnerApi = 'partner_api';
    case Pos = 'pos';
}
