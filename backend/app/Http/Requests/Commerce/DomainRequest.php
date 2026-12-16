<?php

declare(strict_types=1);

namespace App\Http\Requests\Commerce;

use Illuminate\Foundation\Http\FormRequest;

final class DomainRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // A host name with at least two labels; no scheme, port, path, IP or wildcard.
            'domain' => ['required', 'string', 'max:253', 'regex:/^(?=.{4,253}$)(?!-)([a-zA-Z0-9-]{1,63}(?<!-)\.)+[a-zA-Z]{2,63}\.?$/'],
        ];
    }
}
