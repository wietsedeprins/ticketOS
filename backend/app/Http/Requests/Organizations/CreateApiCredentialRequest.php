<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizations;

use App\Domain\ApiCredentials\ApiScope;
use App\Domain\ApiCredentials\Models\ApiCredential;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class CreateApiCredentialRequest extends FormRequest
{
    /**
     * Authorise before validating, so callers without the permission learn
     * nothing about the payload rules. The controller re-checks the policy.
     */
    public function authorize(): bool
    {
        return Gate::allows('create', ApiCredential::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', 'string', Rule::in(ApiScope::all())],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            'rate_limit_per_minute' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.config('ticketos.rate_limits.api_credential_per_minute')],
        ];
    }
}
