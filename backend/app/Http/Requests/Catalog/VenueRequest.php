<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Domain\Events\Enums\RecordStatus;
use App\Domain\Events\Models\Venue;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class VenueRequest extends CatalogRequest
{
    public function authorize(): bool
    {
        $venue = $this->route('venue');

        return $venue instanceof Venue ? Gate::allows('update', $venue) : Gate::allows('create', Venue::class);
    }

    public function rules(): array
    {
        $p = $this->presence();

        return [
            'name' => [$p, 'string', 'min:2', 'max:200'],
            'address_line1' => ['sometimes', 'nullable', 'string', 'max:200'],
            'address_line2' => ['sometimes', 'nullable', 'string', 'max:200'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'country_code' => [$p, 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'timezone' => [$p, 'string', 'timezone:all'],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'status' => $this->isCreate() ? ['prohibited'] : ['sometimes', Rule::enum(RecordStatus::class)],
        ];
    }
}
