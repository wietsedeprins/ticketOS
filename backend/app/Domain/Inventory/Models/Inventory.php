<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The one stock counter of a ticket type, shared by all sales channels.
 * Quantities only change through ReservationService/InventoryService
 * under a row lock; never assign them directly.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $ticket_type_id
 * @property int $total_quantity
 * @property int $reserved_quantity
 * @property int $sold_quantity
 * @property int $version
 */
class Inventory extends Model
{
    use BelongsToOrganization;

    protected $table = 'inventory';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'total_quantity' => 'integer',
            'reserved_quantity' => 'integer',
            'sold_quantity' => 'integer',
            'version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<TicketType, $this>
     */
    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class);
    }

    public function available(): int
    {
        return max(0, $this->total_quantity - $this->reserved_quantity - $this->sold_quantity);
    }
}
