<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Enums;

enum DataExportStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Failed = 'failed';
}
