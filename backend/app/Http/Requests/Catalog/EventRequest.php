<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Domain\Events\Enums\EventVisibility;
use App\Domain\Events\Models\Event;
use App\Domain\Events\Models\Venue;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Status is not editable here: it changes only through the lifecycle
 * endpoints (publish / status). venue_id is a public ID that the controller
 * resolves inside the tenant.
 */
final class EventRequest extends CatalogRequest
{
    protected const DATES = ['starts_at', 'ends_at', 'doors_open_at', 'sales_starts_at', 'sales_ends_at'];

    protected const EXCLUDED = ['venue_id', 'translations'];

    /**
     * The event's own (new) timezone, else its stored one, else the venue's
     * or organization's default as EventService would pick it.
     */
    protected function inputTimezone(): string
    {
        $timezone = $this->validated('timezone');
        if (is_string($timezone) && $timezone !== '') {
            return $timezone;
        }
        $event = $this->route('event');
        if ($event instanceof Event) {
            return $event->timezone;
        }
        $venueId = $this->validated('venue_id');
        $venueZone = is_string($venueId) ? Venue::query()->where('public_id', $venueId)->value('timezone') : null;

        return is_string($venueZone) ? $venueZone : (string) (app(TenantContext::class)->organization()->getAttribute('timezone') ?? 'UTC');
    }

    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event instanceof Event ? Gate::allows('manage', $event) : Gate::allows('create', Event::class);
    }

    public function rules(): array
    {
        $p = $this->presence();
        $cap = (int) config('ticketos.inventory.max_tickets_per_order_cap');

        return [
            'name' => [$p, 'string', 'min:2', 'max:200'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'venue_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'starts_at' => [$p, 'date'],
            'ends_at' => array_values(array_filter([$p, 'date', $this->has('starts_at') ? 'after:starts_at' : null])),
            'doors_open_at' => ['sometimes', 'nullable', 'date'],
            'timezone' => ['sometimes', 'nullable', 'string', 'timezone:all'],
            'currency' => ['sometimes', 'nullable', 'string', Rule::in((array) config('ticketos.events.currencies'))],
            'visibility' => ['sometimes', Rule::enum(EventVisibility::class)],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'max_tickets_per_order' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.$cap],
            'sales_starts_at' => ['sometimes', 'nullable', 'date'],
            'sales_ends_at' => array_values(array_filter(['sometimes', 'nullable', 'date', $this->filled('sales_starts_at') ? 'after:sales_starts_at' : null])),
            'terms_version' => ['sometimes', 'nullable', 'string', 'max:40'],
            ...$this->translationRules(withTerms: true),
        ];
    }
}
