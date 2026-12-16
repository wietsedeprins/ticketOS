<?php

declare(strict_types=1);

namespace App\Domain\Payments\Models;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Enums\SettlementModel;
use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One payment attempt for an order at a provider.
 *
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $order_id
 * @property int $payment_account_id
 * @property string $provider
 * @property SettlementModel $settlement_model
 * @property int $attempt
 * @property string|null $provider_payment_ref
 * @property PaymentStatus $status
 * @property int $amount_minor
 * @property int $refunded_minor
 * @property string $currency
 * @property string|null $checkout_url
 * @property string|null $failure_code
 * @property Carbon|null $paid_at
 * @property Carbon|null $failed_at
 * @property Carbon|null $last_synced_at
 * @property Carbon $created_at
 */
class Payment extends Model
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
            'status' => PaymentStatus::class,
            'settlement_model' => SettlementModel::class,
            'amount_minor' => 'integer',
            'refunded_minor' => 'integer',
            'attempt' => 'integer',
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<PaymentAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class, 'payment_account_id');
    }

    public function refundable(): int
    {
        return $this->status === PaymentStatus::Paid ? $this->amount_minor - $this->refunded_minor : 0;
    }
}
