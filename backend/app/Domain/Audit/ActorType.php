<?php

declare(strict_types=1);

namespace App\Domain\Audit;

enum ActorType: string
{
    case User = 'user';
    case ApiCredential = 'api_credential';
    case System = 'system';
    case PlatformOperator = 'platform_operator';
    // An anonymous storefront buyer, identified only by their order.
    case Customer = 'customer';
}
