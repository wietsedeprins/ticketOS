<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizations;

use App\Domain\Organizations\Enums\MembershipKind;
use App\Domain\Organizations\Models\Invitation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class InviteMemberRequest extends FormRequest
{
    /**
     * Authorise before validating, so callers without the permission learn
     * nothing about the payload rules. The controller re-checks the policy.
     */
    public function authorize(): bool
    {
        return Gate::allows('create', Invitation::class);
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'kind' => ['required', Rule::enum(MembershipKind::class)],
            'role_ids' => ['required', 'array', 'min:1', 'max:20'],
            'role_ids.*' => ['required', 'string', 'ulid'],
        ];
    }
}
