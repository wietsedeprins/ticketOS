<?php

declare(strict_types=1);

namespace App\Http\Requests\Organizations;

use App\Domain\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class UpdateOrganizationRequest extends FormRequest
{
    /**
     * Authorise before validating, so callers without the permission learn
     * nothing about the payload rules. The controller re-checks the policy.
     */
    public function authorize(): bool
    {
        return Gate::allows('update', app(TenantContext::class)->organization());
    }

    public function rules(): array
    {
        return OrganizationProfileRules::rules(creating: false);
    }
}
