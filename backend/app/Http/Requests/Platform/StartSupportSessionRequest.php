<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Domain\SupportAccess\SupportAccessLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StartSupportSessionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'organization_id' => ['required', 'string', 'ulid'],
            'reason' => ['required', 'string', 'min:'.config('ticketos.support.reason_min_length'), 'max:500'],
            'access_level' => ['required', Rule::enum(SupportAccessLevel::class)],
            'duration_minutes' => ['sometimes', 'integer', 'min:5', 'max:'.config('ticketos.support.max_minutes')],
        ];
    }
}
