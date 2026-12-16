<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line of a reservation with its price snapshot: later price changes
 * never alter an existing reservation.
 *
 * @property int $id
 * @property int $reservation_id
 * @property int $ticket_type_id
 * @property int $inventory_id
 * @property int|null $price_rule_id
 * @property string $description_snapshot
 * @property int $quantity
 * @property int $unit_price_minor
 * @property int $discount_minor
 * @property int $line_total_minor
 */
class ReservationItem extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_minor' => 'integer',
            'discount_minor' => 'integer',
            'line_total_minor' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<TicketType, $this>
     */
    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class);
    }
}
