<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Models;

use App\Domain\Events\Models\AccessZone;
use App\Domain\Events\Models\Event;
use App\Domain\Inventory\Models\Inventory;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Ticketing\Enums\TicketCategory;
use App\Domain\Ticketing\Enums\TicketTypeStatus;
use App\Domain\Ticketing\Enums\TicketVisibility;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A sellable ticket product of an event. Its capacity lives in exactly one
 * Inventory row shared by every sales channel.
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $event_id
 * @property string $name
 * @property string $code
 * @property string|null $description
 * @property TicketCategory $category
 * @property int $price_minor
 * @property string $currency
 * @property int $min_per_order
 * @property int $max_per_order
 * @property int $admits
 * @property Carbon|null $sales_starts_at
 * @property Carbon|null $sales_ends_at
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_until
 * @property TicketTypeStatus $status
 * @property TicketVisibility $visibility
 * @property string|null $access_code_hash
 * @property bool $transfer_allowed
 * @property bool $personalization_required
 * @property int $sort_order
 */
class TicketType extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $guarded = ['*'];

    protected $hidden = ['access_code_hash'];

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
            'category' => TicketCategory::class,
            'status' => TicketTypeStatus::class,
            'visibility' => TicketVisibility::class,
            'price_minor' => 'integer',
            'min_per_order' => 'integer',
            'max_per_order' => 'integer',
            'admits' => 'integer',
            'sort_order' => 'integer',
            'sales_starts_at' => 'datetime',
            'sales_ends_at' => 'datetime',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'transfer_allowed' => 'boolean',
            'personalization_required' => 'boolean',
            'settings_json' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return HasOne<Inventory, $this>
     */
    public function inventory(): HasOne
    {
        return $this->hasOne(Inventory::class);
    }

    /**
     * @return HasMany<TicketPriceRule, $this>
     */
    public function priceRules(): HasMany
    {
        return $this->hasMany(TicketPriceRule::class);
    }

    /**
     * @return HasMany<TicketTypeLocalization, $this>
     */
    public function localizations(): HasMany
    {
        return $this->hasMany(TicketTypeLocalization::class);
    }

    /**
     * @return BelongsToMany<AccessZone, $this>
     */
    public function accessZones(): BelongsToMany
    {
        return $this->belongsToMany(AccessZone::class, 'ticket_type_zones');
    }

    /**
     * @return BelongsToMany<SalesChannel, $this>
     */
    public function salesChannels(): BelongsToMany
    {
        return $this->belongsToMany(SalesChannel::class, 'ticket_type_sales_channels');
    }

    public function requiresAccessCode(): bool
    {
        return $this->access_code_hash !== null;
    }

    public function salesWindowOpen(Carbon $at): bool
    {
        return ($this->sales_starts_at === null || $this->sales_starts_at->lte($at))
            && ($this->sales_ends_at === null || $this->sales_ends_at->gt($at));
    }

    public static function hashAccessCode(string $code): string
    {
        return hash('sha256', mb_strtoupper(trim($code)));
    }
}
