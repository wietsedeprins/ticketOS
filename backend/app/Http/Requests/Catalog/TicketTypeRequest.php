<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Domain\Ticketing\Enums\TicketCategory;
use App\Domain\Ticketing\Enums\TicketTypeStatus;
use App\Domain\Ticketing\Enums\TicketVisibility;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Cross-field category rules (free = 0, group admits, combi zones, validity
 * windows, membership access code) live in TicketTypeService, because they
 * also depend on the stored state during a PATCH.
 */
final class TicketTypeRequest extends CatalogRequest
{
    protected const DATES = ['sales_starts_at', 'sales_ends_at', 'valid_from', 'valid_until'];

    protected const EXCLUDED = ['sales_channels', 'access_zone_ids', 'translations'];

    public function authorize(): bool
    {
        return Gate::allows('manage', $this->route('event'));
    }

    public function rules(): array
    {
        $p = $this->presence();
        $cap = (int) config('ticketos.inventory.max_tickets_per_order_cap');

        return [
            'code' => $this->isCreate() ? ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,40}$/'] : ['prohibited'],
            'name' => [$p, 'string', 'min:1', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'category' => [$p, Rule::enum(TicketCategory::class)],
            'price_minor' => [$p, 'integer', 'min:0', 'max:100000000'],
            'capacity' => [$p, 'integer', 'min:0', 'max:10000000'],
            'min_per_order' => ['sometimes', 'integer', 'min:1', 'max:'.$cap],
            'max_per_order' => ['sometimes', 'integer', 'min:1', 'max:'.$cap],
            'admits' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sales_starts_at' => ['sometimes', 'nullable', 'date'],
            'sales_ends_at' => ['sometimes', 'nullable', 'date'],
            'valid_from' => ['sometimes', 'nullable', 'date'],
            'valid_until' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', Rule::enum(TicketTypeStatus::class)],
            'visibility' => ['sometimes', Rule::enum(TicketVisibility::class)],
            'access_code' => ['sometimes', 'nullable', 'string', 'min:4', 'max:64'],
            'transfer_allowed' => ['sometimes', 'boolean'],
            'personalization_required' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            // null/absent on create = every channel of the organization.
            'sales_channels' => ['sometimes', 'nullable', 'array', 'max:50'],
            'sales_channels.*' => ['string', 'max:40', 'distinct'],
            'access_zone_ids' => ['sometimes', 'array', 'max:100'],
            'access_zone_ids.*' => ['string', 'size:26', 'distinct'],
            ...$this->translationRules(),
        ];
    }

    /** @return list<string>|null */
    public function channelKeys(): ?array
    {
        /** @var list<string>|null $keys */
        $keys = $this->validated('sales_channels');

        return $keys;
    }

    /** @return list<string>|null */
    public function zoneIds(): ?array
    {
        /** @var list<string>|null $ids */
        $ids = $this->validated('access_zone_ids');

        return $ids;
    }
}
