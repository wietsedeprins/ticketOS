<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Events\Models\Event;
use App\Domain\Marketing\Enums\DiscountType;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Ticketing\Enums\ActiveStatus;
use App\Domain\Ticketing\Models\TicketType;
use App\Exceptions\ApiException;
use App\Support\Database\RowLockingTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PromotionService
{
    public const EDITABLE = ['name', 'starts_at', 'ends_at', 'usage_limit', 'status'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RowLockingTransaction $transactions,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     * @param  list<string>  $ticketTypeIds  public IDs; must belong to $event
     */
    public function create(TenantContext $context, array $data, ?Event $event, array $ticketTypeIds): Promotion
    {
        return DB::transaction(function () use ($context, $data, $event, $ticketTypeIds): Promotion {
            $code = Promotion::normalizeCode((string) $data['code']);
            if (Promotion::query()->where('code', $code)->exists()) {
                throw new ApiException('promotion_code_taken', __('events.promotion_code_taken'), 409);
            }

            $type = DiscountType::from((string) $data['discount_type']);
            $promotion = new Promotion;
            $promotion->forceFill([
                ...array_intersect_key($data, array_flip(self::EDITABLE)),
                'organization_id' => $context->organizationId(),
                'event_id' => $event?->id,
                'code' => $code,
                'discount_type' => $type,
                'discount_value' => (int) $data['discount_value'],
                'usage_count' => 0,
                'currency' => $type === DiscountType::FixedPerTicket ? ($event?->currency ?? $data['currency'] ?? config('ticketos.events.default_currency')) : null,
                'status' => $data['status'] ?? ActiveStatus::Active,
            ]);

            if ($type === DiscountType::Percentage && ($promotion->discount_value < 1 || $promotion->discount_value > 10000)) {
                throw ValidationException::withMessages(['discount_value' => [__('events.percentage_range')]]);
            }
            if ($promotion->starts_at !== null && $promotion->ends_at !== null && $promotion->ends_at->lte($promotion->starts_at)) {
                throw ValidationException::withMessages(['ends_at' => [__('events.window_order')]]);
            }
            $promotion->save();

            if ($ticketTypeIds !== []) {
                if ($event === null) {
                    throw ValidationException::withMessages(['ticket_type_ids' => [__('events.promotion_ticket_types_need_event')]]);
                }
                $ids = TicketType::query()->where('event_id', $event->id)->whereIn('public_id', $ticketTypeIds)->pluck('id')->all();
                if (count($ids) !== count(array_unique($ticketTypeIds))) {
                    throw ValidationException::withMessages(['ticket_type_ids' => [__('events.unknown_ticket_type')]]);
                }
                $promotion->ticketTypes()->sync($ids);
            }

            $this->audit->record(AuditEntry::inTenant($context, 'promotion.created', 'promotion', $promotion->public_id, after: $this->snapshot($promotion)));

            return $promotion->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function update(TenantContext $context, Promotion $promotion, array $data): Promotion
    {
        return $this->transactions->run(function () use ($context, $promotion, $data): Promotion {
            /** @var Promotion $locked */
            $locked = Promotion::query()->whereKey($promotion->id)->lockForUpdate()->firstOrFail();
            $before = $this->snapshot($locked);
            $locked->forceFill(array_intersect_key($data, array_flip(self::EDITABLE)));

            if ($locked->usage_limit !== null && $locked->usage_limit < $locked->usage_count) {
                throw ValidationException::withMessages(['usage_limit' => [__('events.usage_limit_below_count', ['count' => $locked->usage_count])]]);
            }
            $locked->save();

            $this->audit->record(AuditEntry::inTenant($context, 'promotion.updated', 'promotion', $locked->public_id, $before, $this->snapshot($locked)));

            return $locked->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Promotion $promotion): array
    {
        return [
            'code' => $promotion->code,
            'discount_type' => $promotion->discount_type->value,
            'discount_value' => $promotion->discount_value,
            'usage_limit' => $promotion->usage_limit,
            'starts_at' => $promotion->starts_at?->toIso8601String(),
            'ends_at' => $promotion->ends_at?->toIso8601String(),
            'status' => $promotion->status->value,
        ];
    }
}
