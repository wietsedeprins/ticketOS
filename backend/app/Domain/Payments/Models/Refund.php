<?php

declare(strict_types=1);

namespace App\Domain\Payments\Models;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Enums\RefundStatus;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $order_id
 * @property int $payment_id
 * @property string $kind
 * @property int $amount_minor
 * @property string $currency
 * @property string|null $reason
 * @property RefundStatus $status
 * @property string|null $provider_refund_ref
 * @property string $idempotency_key
 * @property string $request_hash
 * @property string $actor_type
 * @property int|null $requested_by_user_id
 * @property string|null $failure_code
 * @property Carbon|null $completed_at
 * @property Carbon|null $failed_at
 */
class Refund extends Model
{
    use BelongsToOrganization, HasUlids;

    /** Refund of the order's accepted payment: counts in orders.refunded_minor. */
    public const KIND_ORDER = 'order';

    /** Automatic refund of a payment the order could not accept (duplicate, no stock). */
    public const KIND_UNALLOCATED = 'unallocated';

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
            'status' => RefundStatus::class,
            'amount_minor' => 'integer',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsToMany<Ticket, $this> */
    public function tickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'refund_tickets');
    }
}
