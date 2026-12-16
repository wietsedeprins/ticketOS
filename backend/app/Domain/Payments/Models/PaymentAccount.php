<?php

declare(strict_types=1);

namespace App\Domain\Payments\Models;

use App\Domain\Payments\Enums\SettlementModel;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A merchant account at a PSP. organization_id NULL is the TicketOS platform
 * account (model A); otherwise the organizer's own account (model B).
 * Deliberately not tenant-scoped by a global scope: the platform account
 * has no organization. Every lookup goes through PaymentAccountResolver.
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $organization_id
 * @property string $provider
 * @property SettlementModel $settlement_model
 * @property string $mode
 * @property string $display_name
 * @property string $provider_account_ref
 * @property string $webhook_secret
 * @property string $status
 */
class PaymentAccount extends Model
{
    use HasUlids;

    public const MODE_TEST = 'test';

    public const MODE_LIVE = 'live';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    protected $guarded = ['*'];

    protected $hidden = ['webhook_secret'];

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
            'settlement_model' => SettlementModel::class,
            // Encrypted at rest with the application key (CLAUDE.md §7).
            'webhook_secret' => 'encrypted',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
