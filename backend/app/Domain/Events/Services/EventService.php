<?php

declare(strict_types=1);

namespace App\Domain\Events\Services;

use App\Domain\Audit\AuditEntry;
use App\Domain\Audit\AuditLogger;
use App\Domain\Events\Enums\EventStatus;
use App\Domain\Events\Enums\EventVisibility;
use App\Domain\Events\Models\Event;
use App\Domain\Events\Models\EventLocalization;
use App\Domain\Events\Models\Venue;
use App\Domain\Tenancy\TenantContext;
use App\Exceptions\ApiException;
use App\Support\Database\RowLockingTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates and edits events. Status changes go through EventLifecycle; the
 * venue is resolved by the caller inside the tenant (never by raw ID).
 */
final class EventService
{
    public const EDITABLE = [
        'name', 'description', 'starts_at', 'ends_at', 'doors_open_at', 'timezone', 'visibility', 'capacity',
        'max_tickets_per_order', 'sales_starts_at', 'sales_ends_at', 'terms_version',
    ];

    /** Fields that may not change once an event is public: buyers relied on them. */
    private const LOCKED_AFTER_PUBLICATION = ['currency', 'slug'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RowLockingTransaction $transactions,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     * @param  array<string, array{name: string, description?: string|null, terms_text?: string|null}>  $translations
     */
    public function create(TenantContext $context, array $data, ?Venue $venue, array $translations): Event
    {
        return DB::transaction(function () use ($context, $data, $venue, $translations): Event {
            $event = new Event;
            $event->forceFill([
                ...array_intersect_key($data, array_flip(self::EDITABLE)),
                'organization_id' => $context->organizationId(),
                'venue_id' => $venue?->id,
                'slug' => $this->uniqueSlug((int) $context->organizationId(), (string) ($data['slug'] ?? $data['name'])),
                'timezone' => $data['timezone'] ?? $venue?->timezone ?? $context->organization()->getAttribute('timezone') ?? 'UTC',
                'currency' => $data['currency'] ?? config('ticketos.events.default_currency'),
                'status' => EventStatus::Draft,
                'visibility' => $data['visibility'] ?? EventVisibility::Public,
                'created_by' => $context->user()?->id,
            ])->save();

            $this->syncTranslations($event, $translations);

            $this->audit->record(AuditEntry::inTenant($context, 'event.created', 'event', $event->public_id, after: $this->snapshot($event)));

            return $event->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data  validated input
     * @param  array<string, array{name: string, description?: string|null, terms_text?: string|null}>|null  $translations
     */
    public function update(TenantContext $context, Event $event, array $data, ?Venue $venue, bool $venueGiven, ?array $translations): Event
    {
        return $this->transactions->run(function () use ($context, $event, $data, $venue, $venueGiven, $translations): Event {
            /** @var Event $locked */
            $locked = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isFinal()) {
                throw new ApiException('event_not_editable', __('events.not_editable'), 409, ['status' => $locked->status->value]);
            }

            $public = $locked->status !== EventStatus::Draft;
            foreach (self::LOCKED_AFTER_PUBLICATION as $field) {
                if ($public && array_key_exists($field, $data) && $data[$field] !== $locked->getAttribute($field)) {
                    throw new ApiException('event_field_locked', __('events.field_locked', ['field' => $field]), 409, ['field' => $field]);
                }
            }

            $before = $this->snapshot($locked);
            $changes = array_intersect_key($data, array_flip(self::EDITABLE));
            if (! $public && isset($data['slug'])) {
                $changes['slug'] = $this->uniqueSlug($locked->organization_id, (string) $data['slug'], $locked->id);
            }
            if (! $public && isset($data['currency'])) {
                $changes['currency'] = $data['currency'];
            }
            if ($venueGiven) {
                $changes['venue_id'] = $venue?->id;
            }

            $locked->forceFill($changes);
            if ($locked->ends_at->lte($locked->starts_at)) {
                throw new ApiException('validation_failed', __('errors.validation_failed'), 422, ['fields' => ['ends_at' => [__('events.ends_before_start')]]]);
            }
            $locked->save();

            if ($translations !== null) {
                $this->syncTranslations($locked, $translations);
            }

            $this->audit->record(AuditEntry::inTenant($context, 'event.updated', 'event', $locked->public_id, $before, $this->snapshot($locked)));

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string, array{name: string, description?: string|null, terms_text?: string|null}>  $translations
     */
    private function syncTranslations(Event $event, array $translations): void
    {
        foreach ($translations as $locale => $translation) {
            $localization = EventLocalization::query()->where('event_id', $event->id)->where('locale', $locale)->first() ?? new EventLocalization;
            $localization->forceFill([
                'event_id' => $event->id,
                'locale' => $locale,
                'name' => $translation['name'],
                'description' => $translation['description'] ?? null,
                'terms_text' => $translation['terms_text'] ?? null,
            ])->save();
        }

        EventLocalization::query()->where('event_id', $event->id)->whereNotIn('locale', array_keys($translations))->delete();
    }

    private function uniqueSlug(int $organizationId, string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'event';
        $base = mb_substr($base, 0, 100);
        $slug = $base;

        for ($i = 2; Event::query()->withoutGlobalScope('tenant')->where('organization_id', $organizationId)->where('slug', $slug)
            ->when($ignoreId !== null, static fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Event $event): array
    {
        return [
            'name' => $event->name,
            'slug' => $event->slug,
            'status' => $event->status->value,
            'starts_at' => $event->starts_at->toIso8601String(),
            'ends_at' => $event->ends_at->toIso8601String(),
            'timezone' => $event->timezone,
            'currency' => $event->currency,
            'capacity' => $event->capacity,
            'max_tickets_per_order' => $event->max_tickets_per_order,
            'sales_starts_at' => $event->sales_starts_at?->toIso8601String(),
            'sales_ends_at' => $event->sales_ends_at?->toIso8601String(),
            'venue_id' => $event->venue_id,
        ];
    }
}
