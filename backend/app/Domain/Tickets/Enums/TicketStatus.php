<?php

declare(strict_types=1);

namespace App\Domain\Tickets\Enums;

/**
 * Ticket statuses used so far (PRD §4.6). transferred and checked_in follow
 * with transfers and access control (Sprint 4). A ticket is only ever
 * created as active, after a confirmed payment or an explicit free order.
 */
enum TicketStatus: string
{
    case Active = 'active';
    case Refunded = 'refunded';
    case Revoked = 'revoked';
}
