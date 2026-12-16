<?php

declare(strict_types=1);

namespace App\Domain\Events\Models;

use App\Domain\Events\Enums\EventStatus;
use App\Domain\Events\Enums\EventVisibility;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Times are UTC; `timezone` (IANA) is the local timezone for display.
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int|null $venue_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property Carbon|null $doors_open_at
 * @property string $timezone
 * @property string $currency
 * @property EventStatus $status
 * @property EventVisibility $visibility
 * @property int|null $capacity
 * @property int|null $max_tickets_per_order
 * @property Carbon|null $publish_at
 * @property Carbon|null $published_at
 * @property Carbon|null $sales_starts_at
 * @property Carbon|null $sales_ends_at
 * @property Carbon|null $cancelled_at
 * @property string|null $terms_version
 */
class Event extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $guarded = ['*'];

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return [
            'status' => EventStatus::class,
            'visibility' => EventVisibility::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'doors_open_at' => 'datetime',
            'publish_at' => 'datetime',
            'published_at' => 'datetime',
            'sales_starts_at' => 'datetime',
            'sales_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'capacity' => 'integer',
            'max_tickets_per_order' => 'integer',
            'settings_json' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    /**
     * @return HasMany<EventLocalization, $this>
     */
    public function localizations(): HasMany
    {
        return $this->hasMany(EventLocalization::class);
    }

    /**
     * @return HasMany<AccessZone, $this>
     */
    public function accessZones(): HasMany
    {
        return $this->hasMany(AccessZone::class);
    }

    /**
     * @return HasMany<TicketType, $this>
     */
    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    /** Effective maximum tickets per order (event setting or platform default). */
    public function maxTicketsPerOrder(): int
    {
        return $this->max_tickets_per_order ?? (int) config('ticketos.inventory.default_max_tickets_per_order');
    }

    /** Whether the event-level sales window is open at the given moment. */
    public function salesWindowOpen(Carbon $at): bool
    {
        return ($this->sales_starts_at === null || $this->sales_starts_at->lte($at))
            && ($this->sales_ends_at === null || $this->sales_ends_at->gt($at))
            && $this->ends_at->gt($at);
    }
}
