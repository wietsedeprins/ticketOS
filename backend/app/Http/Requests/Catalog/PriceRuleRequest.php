<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Domain\Ticketing\Enums\ActiveStatus;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class PriceRuleRequest extends CatalogRequest
{
    protected const DATES = ['starts_at', 'ends_at'];

    public function authorize(): bool
    {
        return Gate::allows('manage', $this->route('event'));
    }

    public function rules(): array
    {
        $p = $this->presence();

        return [
            'name' => [$p, 'string', 'min:1', 'max:120'],
            'price_minor' => [$p, 'integer', 'min:1', 'max:100000000'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
            'priority' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'status' => ['sometimes', Rule::enum(ActiveStatus::class)],
        ];
    }
}
