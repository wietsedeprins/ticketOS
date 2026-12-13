<?php

declare(strict_types=1);

namespace App\Domain\Audit\Exceptions;

use LogicException;

final class AppendOnlyViolation extends LogicException
{
    public static function forOperation(string $model, string $operation): self
    {
        return new self("{$model} records are append-only; {$operation} is not allowed.");
    }
}
