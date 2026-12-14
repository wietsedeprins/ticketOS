<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

final class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:200'],
            'mfa_code' => ['nullable', 'string', 'max:32'],
            // Only for POST /auth/tokens (mobile).
            'device_name' => ['sometimes', 'required', 'string', 'max:120'],
        ];
    }
}
