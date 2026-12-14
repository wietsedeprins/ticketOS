<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Validation\Rules\Password;

final class PasswordRules
{
    /**
     * @return list<mixed>
     */
    public static function new(): array
    {
        return ['required', 'string', 'max:200', 'confirmed', Password::min((int) config('ticketos.auth.password_min_length'))->letters()->numbers()];
    }
}
