<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class UpdateMembershipRequest extends FormRequest
{
    /**
     * Authorise before validating, so callers without the permission learn
     * nothing about the payload rules. The controller re-checks the policy.
     */
    public function authorize(): bool
    {
        return Gate::allows('update', $this->route('membership'));
    }

    public function rules(): array
    {
        // Revocation has its own endpoint (DELETE).
        return ['status' => ['required', Rule::in(['active', 'suspended'])]];
    }
}
