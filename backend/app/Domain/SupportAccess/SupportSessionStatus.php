<?php

declare(strict_types=1);

namespace App\Domain\SupportAccess;

enum SupportSessionStatus: string
{
    case Active = 'active';
    case Ended = 'ended';
    case Expired = 'expired';
}
