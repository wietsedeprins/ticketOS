<?php

declare(strict_types=1);

namespace App\Http\Requests\Commerce;

use Illuminate\Foundation\Http\FormRequest;

/** Either ticket_ids or amount_minor (or neither = refund everything left). */
final class RefundOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'ticket_ids' => ['sometimes', 'array', 'min:1', 'max:200', 'prohibits:amount_minor'],
            'ticket_ids.*' => ['string', 'size:26', 'distinct'],
            'amount_minor' => ['sometimes', 'integer', 'min:1', 'max:100000000'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }
}
