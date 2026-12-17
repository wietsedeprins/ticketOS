<?php

declare(strict_types=1);

namespace App\Domain\Orders\Models;

use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable snapshot of one order line: everything needed to explain the
 * amount later, independent of current prices and settings.
 *
 * @property int $id
 * @property int $order_id
 * @property int $ticket_type_id
 * @property int|null $price_rule_id
 * @property string $description_snapshot
 * @property string $category_snapshot
 * @property int $quantity
 * @property int $admits
 * @property int $unit_price_minor
 * @property int $discount_minor
 * @property int $service_fee_unit_minor
 * @property int $service_fee_minor
 * @property int $tax_rate_bp
 * @property int $service_fee_tax_rate_bp
 * @property int $tax_minor
 * @property int $line_total_minor
 */
class OrderItem extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'admits' => 'integer',
            'unit_price_minor' => 'integer',
            'discount_minor' => 'integer',
            'service_fee_unit_minor' => 'integer',
            'service_fee_minor' => 'integer',
            'tax_rate_bp' => 'integer',
            'service_fee_tax_rate_bp' => 'integer',
            'tax_minor' => 'integer',
            'line_total_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<TicketType, $this> */
    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class);
    }

    /**
     * Amount paid for the n-th ticket (1-based) of this line. The line total
     * is split evenly; the first (total mod quantity) tickets carry one extra
     * cent, so the shares always add up to the line total exactly.
     */
    public function ticketShare(int $sequence): int
    {
        $base = intdiv($this->line_total_minor, $this->quantity);

        return $base + ($sequence <= $this->line_total_minor % $this->quantity ? 1 : 0);
    }
}
