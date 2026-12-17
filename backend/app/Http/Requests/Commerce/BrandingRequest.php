<?php

declare(strict_types=1);

namespace App\Http\Requests\Commerce;

use Illuminate\Foundation\Http\FormRequest;

final class BrandingRequest extends FormRequest
{
    public function rules(): array
    {
        $color = ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];

        return [
            'display_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:200'],
            'primary_color' => $color,
            'accent_color' => $color,
            'support_email' => ['sometimes', 'nullable', 'string', 'email:rfc', 'max:254'],
        ];
    }
}
