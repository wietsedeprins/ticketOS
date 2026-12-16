<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Domain\Marketing\Enums\DiscountType;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Ticketing\Enums\ActiveStatus;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Code, discount and scope are fixed after creation: changing them under
 * reservations already priced with the code would make totals inconsistent.
 */
final class PromotionRequest extends CatalogRequest
{
    protected const DATES = ['starts_at', 'ends_at'];

    protected const EXCLUDED = ['event_id', 'ticket_type_ids'];

    public function authorize(): bool
    {
        $promotion = $this->route('promotion');

        return $promotion instanceof Promotion ? Gate::allows('update', $promotion) : Gate::allows('create', Promotion::class);
    }

    public function rules(): array
    {
        $common = [
            'name' => [$this->presence(), 'string', 'min:2', 'max:120'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
            'usage_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'status' => ['sometimes', Rule::enum(ActiveStatus::class)],
        ];

        if (! $this->isCreate()) {
            return $common;
        }

        return [
            ...$common,
            'code' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{3,40}$/'],
            'discount_type' => ['required', Rule::enum(DiscountType::class)],
            // Percentage in basis points (1–10000); fixed amount in minor units.
            'discount_value' => ['required', 'integer', 'min:1', 'max:100000000'],
            'currency' => ['sometimes', 'nullable', 'string', Rule::in((array) config('ticketos.events.currencies'))],
            'event_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'ticket_type_ids' => ['sometimes', 'array', 'max:100'],
            'ticket_type_ids.*' => ['string', 'size:26', 'distinct'],
        ];
    }
}
