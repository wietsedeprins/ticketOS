<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Domain\Events\Enums\RecordStatus;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AccessZoneRequest extends CatalogRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage', $this->route('event'));
    }

    public function rules(): array
    {
        $p = $this->presence();

        return [
            'code' => $this->isCreate() ? ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,40}$/'] : ['prohibited'],
            'name' => [$p, 'string', 'min:1', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'is_default' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::enum(RecordStatus::class)],
        ];
    }
}
