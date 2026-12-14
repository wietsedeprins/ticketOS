<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class SyncMemberRolesRequest extends FormRequest
{
    /**
     * Authorise before validating, so callers without the permission learn
     * nothing about the payload rules. The controller re-checks the policy.
     */
    public function authorize(): bool
    {
        return Gate::allows('assignRoles', $this->route('membership'));
    }

    public function rules(): array
    {
        return [
            'role_ids' => ['present', 'array', 'max:20'],
            'role_ids.*' => ['required', 'string', 'ulid'],
        ];
    }
}
