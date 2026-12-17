<?php

declare(strict_types=1);

namespace App\Domain\Storefront;

enum DomainStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Failed = 'failed';
}
