<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use Illuminate\Support\Str;

/**
 * E-mail addresses are compared and stored in one normalized form so the
 * unique index on users.email means "unique normalized e-mail".
 */
final class EmailAddress
{
    public static function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }
}
