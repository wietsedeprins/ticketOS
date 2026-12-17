<?php

declare(strict_types=1);

namespace App\Http\Requests\Commerce;

use App\Domain\Payments\Enums\SettlementModel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Bounds come from configuration (ticketos.commerce.max_*), not code. The
 * correct VAT rate is the organizer's/tax adviser's responsibility.
 */
final class CommerceSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        $c = config('ticketos.commerce');

        return [
            'payment_route' => ['sometimes', Rule::enum(SettlementModel::class)],
            'ticket_tax_rate_bp' => ['sometimes', 'integer', 'min:0', 'max:'.(int) $c['max_tax_rate_bp']],
            'service_fee_fixed_minor' => ['sometimes', 'integer', 'min:0', 'max:'.(int) $c['max_service_fee_minor']],
            'service_fee_rate_bp' => ['sometimes', 'integer', 'min:0', 'max:'.(int) $c['max_service_fee_rate_bp']],
            'service_fee_tax_rate_bp' => ['sometimes', 'integer', 'min:0', 'max:'.(int) $c['max_tax_rate_bp']],
        ];
    }
}
