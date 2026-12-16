<?php

declare(strict_types=1);

namespace App\Domain\Tickets\Models;

use App\Domain\Events\Models\Event;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Ticketing\Models\TicketType;
use App\Domain\Tickets\Enums\TicketStatus;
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
 * @property int $order_id
 * @property int $order_item_id
 * @property int $ticket_type_id
 * @property int $customer_id
 * @property int $sequence
 * @property string $ticket_number
 * @property TicketStatus $status
 * @property int $admits
 * @property int $current_token_version
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_until
 * @property Carbon $issued_at
 * @property Carbon|null $refunded_at
 * @property Carbon|null $revoked_at
 */
class Ticket extends Model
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
            'status' => TicketStatus::class,
            'sequence' => 'integer',
            'admits' => 'integer',
            'current_token_version' => 'integer',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'issued_at' => 'datetime',
            'refunded_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /** @return BelongsTo<TicketType, $this> */
    public function ticketType(): BelongsTo
    {
        return $this->belongsTo(TicketType::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<TicketToken, $this> */
    public function tokens(): HasMany
    {
        return $this->hasMany(TicketToken::class);
    }
}
