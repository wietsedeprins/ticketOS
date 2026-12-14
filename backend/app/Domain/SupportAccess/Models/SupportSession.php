<?php

declare(strict_types=1);

namespace App\Domain\SupportAccess\Models;

use App\Domain\Organizations\Models\Organization;
use App\Domain\SupportAccess\SupportAccessLevel;
use App\Domain\SupportAccess\SupportSessionStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Not tenant-scoped: support sessions are platform records about a tenant.
 *
 * @property int $id
 * @property string $public_id
 * @property int $operator_user_id
 * @property int $organization_id
 * @property string $reason
 * @property SupportAccessLevel $access_level
 * @property SupportSessionStatus $status
 * @property Carbon $started_at
 * @property Carbon $expires_at
 * @property Carbon|null $ended_at
 */
class SupportSession extends Model
{
    use HasUlids;

    protected $guarded = ['*'];

    protected $hidden = ['id', 'operator_user_id', 'organization_id', 'device_fingerprint'];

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
            'access_level' => SupportAccessLevel::class,
            'status' => SupportSessionStatus::class,
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_user_id');
    }

    public function isActive(): bool
    {
        return $this->status === SupportSessionStatus::Active && $this->expires_at->isFuture();
    }
}
