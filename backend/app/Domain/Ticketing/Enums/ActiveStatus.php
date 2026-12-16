<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Enums;

/** On/off status of sales channels and price rules. */
enum ActiveStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
