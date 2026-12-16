<?php

declare(strict_types=1);

namespace App\Domain\Payments\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Durable record of every webhook delivery, valid or not.
 *
 * @property int $id
 * @property string $provider
 * @property string|null $provider_event_id
 * @property string|null $claimed_event_id
 * @property int|null $payment_account_id
 * @property string|null $resource_ref
 * @property bool $signature_valid
 * @property array<string, mixed>|null $payload_json
 * @property string $processing_status
 * @property int $attempts
 * @property string|null $error_code
 * @property Carbon $received_at
 * @property Carbon|null $processed_at
 */
class PaymentWebhookEvent extends Model
{
    public const RECEIVED = 'received';

    public const PROCESSED = 'processed';

    public const IGNORED = 'ignored';

    public const FAILED = 'failed';

    public const REJECTED = 'rejected';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'payload_json' => 'array',
            'attempts' => 'integer',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
