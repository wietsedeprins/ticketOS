<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Models;

use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Ticketing\Enums\ActiveStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A time-bound price of a ticket type (early bird, regular, late bird
 * phases). The active rule with the highest priority wins; without an
 * active rule the ticket type's base price applies (PriceCalculator).
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $ticket_type_id
 * @property string $name
 * @property int $price_minor
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property int $priority
 * @property ActiveStatus $status
 */
class TicketPriceRule extends Model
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
            'status' => ActiveStatus::class,
            'price_minor' => 'integer',
            'priority' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<TicketType, $this>
     */
    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class);
    }

    public function appliesAt(Carbon $at): bool
    {
        return $this->status === ActiveStatus::Active
            && ($this->starts_at === null || $this->starts_at->lte($at))
            && ($this->ends_at === null || $this->ends_at->gt($at));
    }
}
