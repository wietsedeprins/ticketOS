<?php

declare(strict_types=1);

namespace App\Domain\Events\Enums;

/** Status of configuration records that are archived instead of deleted (venues, access zones). */
enum RecordStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
