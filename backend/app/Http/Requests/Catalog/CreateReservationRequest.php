<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Only identifiers and quantities are accepted. Any price, total or discount
 * field a client sends is not part of the validated data and is ignored:
 * prices are always computed server-side.
 */
final class CreateReservationRequest extends FormRequest
{
    public function rules(): array
    {
        $cap = (int) config('ticketos.inventory.max_tickets_per_order_cap');

        return [
            'event_id' => ['required', 'string', 'size:26'],
            'sales_channel' => ['sometimes', 'nullable', 'string', 'max:40'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['array'],
            'items.*.ticket_type_id' => ['required', 'string', 'size:26', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.$cap],
            'promotion_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'access_code' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }

    /** @return array<string, int> ticket type public ID => quantity */
    public function items(): array
    {
        $items = [];
        /** @var list<array{ticket_type_id: string, quantity: int|string}> $rows */
        $rows = $this->validated('items');
        foreach ($rows as $row) {
            $items[$row['ticket_type_id']] = (int) $row['quantity'];
        }

        return $items;
    }
}
