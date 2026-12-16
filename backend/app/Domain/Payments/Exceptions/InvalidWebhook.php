<?php

declare(strict_types=1);

namespace App\Domain\Payments\Exceptions;

use RuntimeException;

final class InvalidWebhook extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Invalid webhook: '.$reason);
    }
}
