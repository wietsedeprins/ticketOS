<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizations;

use App\Domain\Authorization\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class RoleRequest extends FormRequest
{
    /**
     * Authorise before validating, so callers without the permission learn
     * nothing about the payload rules. The controller re-checks the policy.
     */
    public function authorize(): bool
    {
        return $this->route('role') !== null
            ? Gate::allows('update', $this->route('role'))
            : Gate::allows('create', Role::class);
    }

    public function rules(): array
    {
        $req = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'min:2', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'permissions' => [$req, 'array', 'min:1', 'max:100'],
            'permissions.*' => ['required', 'string', 'max:96'],
        ];
    }
}
