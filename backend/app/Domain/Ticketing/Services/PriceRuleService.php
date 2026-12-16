<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Ticketing\Enums\ActiveStatus;
use App\Domain\Ticketing\Enums\TicketCategory;
use App\Domain\Ticketing\Models\TicketPriceRule;
use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Validation\ValidationException;

/**
 * Price phases (early bird, regular, late bird). Existing reservations keep
 * their price snapshot; rules only affect new reservations.
 */
final class PriceRuleService
{
    public const EDITABLE = ['name', 'price_minor', 'starts_at', 'ends_at', 'priority', 'status'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function create(TenantContext $context, TicketType $ticketType, array $data): TicketPriceRule
    {
        if ($ticketType->category === TicketCategory::FreeRegistration) {
            throw ValidationException::withMessages(['price_minor' => [__('events.free_without_price_rules')]]);
        }

        $rule = new TicketPriceRule;
        $rule->forceFill([
            ...array_intersect_key($data, array_flip(self::EDITABLE)),
            'organization_id' => $ticketType->organization_id,
            'ticket_type_id' => $ticketType->id,
            'status' => $data['status'] ?? ActiveStatus::Active,
        ]);
        $this->assertWindow($rule);
        $rule->save();

        $this->audit->record(AuditEntry::inTenant($context, 'price_rule.created', 'price_rule', $rule->public_id, after: $this->snapshot($rule)));

        return $rule->refresh();
    }

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function update(TenantContext $context, TicketPriceRule $rule, array $data): TicketPriceRule
    {
        $before = $this->snapshot($rule);
        $rule->forceFill(array_intersect_key($data, array_flip(self::EDITABLE)));
        $this->assertWindow($rule);
        $rule->save();

        $this->audit->record(AuditEntry::inTenant($context, 'price_rule.updated', 'price_rule', $rule->public_id, $before, $this->snapshot($rule)));

        return $rule->refresh();
    }

    private function assertWindow(TicketPriceRule $rule): void
    {
        if ($rule->starts_at !== null && $rule->ends_at !== null && $rule->ends_at->lte($rule->starts_at)) {
            throw ValidationException::withMessages(['ends_at' => [__('events.window_order')]]);
        }
        if ($rule->price_minor === 0) {
            throw ValidationException::withMessages(['price_minor' => [__('events.zero_price_requires_free')]]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(TicketPriceRule $rule): array
    {
        return [
            'name' => $rule->name,
            'price_minor' => $rule->price_minor,
            'starts_at' => $rule->starts_at?->toIso8601String(),
            'ends_at' => $rule->ends_at?->toIso8601String(),
            'priority' => $rule->priority,
            'status' => $rule->status->value,
        ];
    }
}
