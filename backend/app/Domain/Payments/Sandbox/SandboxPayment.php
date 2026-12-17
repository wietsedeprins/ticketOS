<?php

declare(strict_types=1);

namespace App\Domain\Payments\Sandbox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * State of the built-in test PSP. Plays the external provider: TicketOS
 * code outside the Sandbox namespace only reaches it through the
 * PaymentProvider interface and signed webhooks.
 *
 * @property int $id
 * @property string $ref
 * @property string $account_ref
 * @property int $amount_minor
 * @property int $refunded_minor
 * @property string $currency
 * @property string $description
 * @property string $status
 * @property string $redirect_url
 * @property string $webhook_url
 * @property string $merchant_reference
 * @property Carbon $expires_at
 * @property Carbon|null $paid_at
 */
class SandboxPayment extends Model
{
    protected $table = 'sandbox_psp_payments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'refunded_minor' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }
}
