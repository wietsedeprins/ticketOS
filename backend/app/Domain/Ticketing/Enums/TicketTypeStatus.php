<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Enums;

/** draft: being configured; active: on sale (within its windows); paused: temporarily not sold; archived: never sold again. */
enum TicketTypeStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Paused = 'paused';
    case Archived = 'archived';
}
