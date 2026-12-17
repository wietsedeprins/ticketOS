<?php

declare(strict_types=1);

namespace App\Domain\Payments\Sandbox;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $ref
 * @property string $payment_ref
 * @property int $amount_minor
 * @property string $status
 * @property string $merchant_reference
 */
class SandboxRefund extends Model
{
    protected $table = 'sandbox_psp_refunds';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }
}
