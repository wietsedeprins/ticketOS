<?php

declare(strict_types=1);

namespace App\Domain\Events\Services;

use App\Domain\Audit\ActorType;
use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Events\Enums\EventStatus;
use App\Domain\Events\Models\Event;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Ticketing\Enums\TicketTypeStatus;
use App\Domain\Ticketing\Models\TicketType;
use App\Exceptions\ApiException;
use App\Support\Database\RowLockingTransaction;
use Illuminate\Support\Carbon;

/**
 * The event state machine (PRD §4.2). Every status change locks the event
 * row (lock order: event before inventory), checks the transition table
 * in EventStatus, and is audited.
 */
final class EventLifecycle
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ReservationService $reservations,
        private readonly RowLockingTransaction $transactions,
    ) {}

    /**
     * Publish now, or schedule when $publishAt is in the future.
     */
    public function publish(TenantContext $context, Event $event, ?Carbon $publishAt): Event
    {
        $target = $publishAt !== null && $publishAt->isFuture() ? EventStatus::Scheduled : EventStatus::Published;

        return $this->transition($context, $event, $target, $publishAt);
    }

    public function transition(TenantContext $context, Event $event, EventStatus $target, ?Carbon $publishAt = null): Event
    {
        [$updated, $before] = $this->transactions->run(function () use ($event, $target, $publishAt): array {
            /** @var Event $locked */
            $locked = Event::query()->withoutGlobalScope('tenant')->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $before = $locked->status;

            if (! $before->canTransitionTo($target)) {
                throw new ApiException('invalid_status_transition', __('events.invalid_transition', ['from' => $before->value, 'to' => $target->value]), 409, [
                    'from' => $before->value,
                    'to' => $target->value,
                    'allowed' => array_map(static fn (EventStatus $s): string => $s->value, $before->allowedTransitions()),
                ]);
            }

            if ($target === EventStatus::Published || $target === EventStatus::Scheduled) {
                $this->assertPublishable($locked);
            }

            $now = Carbon::now();
            $locked->forceFill(match ($target) {
                EventStatus::Scheduled => ['status' => $target, 'publish_at' => $publishAt],
                EventStatus::Published => ['status' => $target, 'publish_at' => null, 'published_at' => $locked->published_at ?? $now],
                EventStatus::Draft => ['status' => $target, 'publish_at' => null],
                EventStatus::Cancelled => ['status' => $target, 'cancelled_at' => $now],
                default => ['status' => $target],
            })->save();

            return [$locked, $before];
        });

        $this->audit->record(AuditEntry::inTenant($context, 'event.status_changed', 'event', $updated->public_id, ['status' => $before->value], ['status' => $updated->status->value]));

        // Outside the status transaction: each release locks its own rows.
        if ($updated->status === EventStatus::Cancelled) {
            $this->reservations->releaseAllForEvent($updated);
        }

        return $updated->refresh();
    }

    /**
     * Publishes scheduled events whose publish_at has passed (scheduler).
     *
     * @return int number of events published
     */
    public function publishDue(): int
    {
        $published = 0;

        $ids = Event::query()->withoutGlobalScope('tenant')
            ->where('status', EventStatus::Scheduled)
            ->where('publish_at', '<=', Carbon::now())
            ->pluck('id');

        foreach ($ids as $id) {
            $done = $this->transactions->run(function () use ($id): ?Event {
                $locked = Event::query()->withoutGlobalScope('tenant')->whereKey($id)->lockForUpdate()->first();
                if ($locked === null || $locked->status !== EventStatus::Scheduled || $locked->publish_at?->isFuture()) {
                    return null;
                }

                $locked->forceFill(['status' => EventStatus::Published, 'publish_at' => null, 'published_at' => Carbon::now()])->save();

                return $locked;
            });

            if ($done !== null) {
                $published++;
                $this->audit->record(new AuditEntry('event.status_changed', ActorType::System, organizationId: $done->organization_id,
                    targetType: 'event', targetId: $done->public_id, before: ['status' => EventStatus::Scheduled->value], after: ['status' => EventStatus::Published->value]));
            }
        }

        return $published;
    }

    private function assertPublishable(Event $event): void
    {
        $organization = Organization::query()->whereKey($event->organization_id)->first(['id', 'status']);
        if ($organization?->status !== OrganizationStatus::Active) {
            throw new ApiException('organization_not_active', __('inventory.organization_not_active'), 409);
        }

        if (! $event->ends_at->isFuture()) {
            throw new ApiException('event_already_ended', __('events.already_ended'), 409);
        }

        $sellable = TicketType::query()->withoutGlobalScope('tenant')
            ->where('event_id', $event->id)
            ->whereIn('status', [TicketTypeStatus::Active, TicketTypeStatus::Paused])
            ->exists();

        if (! $sellable) {
            throw new ApiException('event_without_ticket_types', __('events.without_ticket_types'), 409);
        }
    }
}
