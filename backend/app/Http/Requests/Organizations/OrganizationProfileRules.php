<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizations;

use Illuminate\Validation\Rule;

final class OrganizationProfileRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'min:2', 'max:160'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'vat_number' => ['sometimes', 'nullable', 'string', 'max:32', 'regex:/^[A-Za-z]{2}[A-Za-z0-9.\- ]{2,30}$/'],
            'company_number' => ['sometimes', 'nullable', 'string', 'max:32'],
            'billing_email' => ['sometimes', 'nullable', 'string', 'email:rfc', 'max:254'],
            'country_code' => [$req, 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'default_locale' => ['sometimes', 'string', Rule::in(config('app.supported_locales'))],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
        ];
    }
}
