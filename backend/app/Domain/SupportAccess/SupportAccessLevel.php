<?php

declare(strict_types=1);

namespace App\Domain\SupportAccess;

enum SupportAccessLevel: string
{
    case ReadOnly = 'read_only';
    case ReadWrite = 'read_write';
}
