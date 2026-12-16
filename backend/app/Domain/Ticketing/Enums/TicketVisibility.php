<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Enums;

/** hidden ticket types are not listed publicly; with an access code they serve presales and memberships. */
enum TicketVisibility: string
{
    case Public = 'public';
    case Hidden = 'hidden';
}
