<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

enum UserStatus: string
{
    case Active = 'active';
    /** Blocked by the platform; cannot log in, existing sessions are rejected. */
    case Blocked = 'blocked';
}
