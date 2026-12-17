<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Public checkout. Only identifiers, quantities, codes and buyer details
 * are accepted; prices, fees, totals or discounts sent by a client are not
 * part of the validated data and are ignored (CLAUDE.md §15).
 */
final class CheckoutRequest extends FormRequest
{
    public function rules(): array
    {
        $cap = (int) config('ticketos.inventory.max_tickets_per_order_cap');

        return [
            'organization' => ['required', 'string', 'max:80'],
            'event_id' => ['required', 'string', 'size:26'],
            'channel' => ['required', Rule::in(['marketplace', 'organizer_store'])],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['array'],
            'items.*.ticket_type_id' => ['required', 'string', 'size:26', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.$cap],
            'promotion_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'access_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'buyer' => ['required', 'array'],
            'buyer.email' => ['required', 'string', 'email:rfc', 'max:254'],
            'buyer.first_name' => ['required', 'string', 'max:100'],
            'buyer.last_name' => ['required', 'string', 'max:100'],
            'locale' => ['sometimes', Rule::in((array) config('ticketos.events.locales'))],
            // Opt-in only, never pre-ticked by the server (CLAUDE.md §9).
            'organizer_marketing_opt_in' => ['sometimes', 'boolean'],
            'terms_accepted' => ['accepted'],
        ];
    }

    /** @return array<string, int> */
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

    /** @return array{email: string, first_name: string, last_name: string} */
    public function buyer(): array
    {
        /** @var array{email: string, first_name: string, last_name: string} $buyer */
        $buyer = $this->validated('buyer');

        return ['email' => $buyer['email'], 'first_name' => $buyer['first_name'], 'last_name' => $buyer['last_name']];
    }
}
