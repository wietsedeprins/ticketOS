<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Events\Models\Event;
use App\Domain\Inventory\Enums\ReservationStatus;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Ticketing\Models\SalesChannel;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $event_id
 * @property int $sales_channel_id
 * @property int|null $promotion_id
 * @property ReservationStatus $status
 * @property string $currency
 * @property int $subtotal_minor
 * @property int $discount_minor
 * @property int $total_minor
 * @property Carbon $expires_at
 * @property string $idempotency_key
 * @property string $request_hash
 * @property string $actor_type
 * @property int|null $created_by_user_id
 * @property int|null $api_credential_id
 * @property Carbon|null $released_at
 * @property Carbon|null $expired_at
 * @property Carbon|null $converted_at
 */
class Reservation extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $guarded = ['*'];

    protected $hidden = ['request_hash'];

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
            'status' => ReservationStatus::class,
            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'total_minor' => 'integer',
            'expires_at' => 'datetime',
            'released_at' => 'datetime',
            'expired_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ReservationItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ReservationItem::class);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<SalesChannel, $this>
     */
    public function salesChannel(): BelongsTo
    {
        return $this->belongsTo(SalesChannel::class);
    }

    /**
     * @return BelongsTo<Promotion, $this>
     */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /** Active and not yet past its expiry (the expiry job may not have run yet). */
    public function isHolding(Carbon $at): bool
    {
        return $this->status === ReservationStatus::Active && $this->expires_at->gt($at);
    }
}
