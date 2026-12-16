<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Models;

use App\Domain\Events\Models\Event;
use App\Domain\Marketing\Enums\DiscountType;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Ticketing\Enums\ActiveStatus;
use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A promotion code. usage_count counts active and converted reservations
 * that used the code; it is changed only under a row lock by the
 * reservation engine (and guarded by a CHECK constraint).
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int|null $event_id
 * @property string $code
 * @property string $name
 * @property DiscountType $discount_type
 * @property int $discount_value
 * @property string|null $currency
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property int|null $usage_limit
 * @property int $usage_count
 * @property ActiveStatus $status
 */
class Promotion extends Model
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
            'discount_type' => DiscountType::class,
            'status' => ActiveStatus::class,
            'discount_value' => 'integer',
            'usage_limit' => 'integer',
            'usage_count' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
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
     * Ticket types the code is limited to; none means every ticket type
     * (of its event, or of the organization when it has no event).
     *
     * @return BelongsToMany<TicketType, $this>
     */
    public function ticketTypes(): BelongsToMany
    {
        return $this->belongsToMany(TicketType::class, 'promotion_ticket_types');
    }

    public static function normalizeCode(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    public function isRedeemableAt(Carbon $at): bool
    {
        return $this->status === ActiveStatus::Active
            && ($this->starts_at === null || $this->starts_at->lte($at))
            && ($this->ends_at === null || $this->ends_at->gt($at));
    }
}
