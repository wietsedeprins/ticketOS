<?php

declare(strict_types=1);

namespace App\Domain\Orders\Data;

use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Enums\SettlementModel;

/**
 * Per-organization commerce settings with platform defaults (ADR-0013 §3).
 * Stored in organizations.settings_json under "commerce".
 */
final readonly class CommerceSettings
{
    public const KEYS = ['payment_route', 'ticket_tax_rate_bp', 'service_fee_fixed_minor', 'service_fee_rate_bp', 'service_fee_tax_rate_bp'];

    public function __construct(
        public SettlementModel $paymentRoute,
        public int $ticketTaxRateBp,
        public int $serviceFeeFixedMinor,
        public int $serviceFeeRateBp,
        public int $serviceFeeTaxRateBp,
    ) {}

    public static function for(Organization $organization): self
    {
        $stored = (array) $organization->setting('commerce', []);
        $defaults = config('ticketos.commerce');

        return new self(
            SettlementModel::tryFrom((string) ($stored['payment_route'] ?? $defaults['default_payment_route'])) ?? SettlementModel::Platform,
            (int) ($stored['ticket_tax_rate_bp'] ?? $defaults['default_ticket_tax_rate_bp']),
            (int) ($stored['service_fee_fixed_minor'] ?? $defaults['default_service_fee_fixed_minor']),
            (int) ($stored['service_fee_rate_bp'] ?? $defaults['default_service_fee_rate_bp']),
            (int) ($stored['service_fee_tax_rate_bp'] ?? $defaults['default_service_fee_tax_rate_bp']),
        );
    }

    /** @return array<string, int|string> */
    public function toArray(): array
    {
        return [
            'payment_route' => $this->paymentRoute->value,
            'ticket_tax_rate_bp' => $this->ticketTaxRateBp,
            'service_fee_fixed_minor' => $this->serviceFeeFixedMinor,
            'service_fee_rate_bp' => $this->serviceFeeRateBp,
            'service_fee_tax_rate_bp' => $this->serviceFeeTaxRateBp,
        ];
    }
}
