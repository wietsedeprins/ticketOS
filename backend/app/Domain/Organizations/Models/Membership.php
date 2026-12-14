<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Models;

use App\Domain\Authorization\Models\Role;
use App\Domain\Organizations\Enums\MembershipKind;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property int $user_id
 * @property MembershipKind $kind
 * @property MembershipStatus $status
 */
class Membership extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $table = 'organization_memberships';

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
            'kind' => MembershipKind::class,
            'status' => MembershipStatus::class,
            'joined_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'membership_roles', 'membership_id', 'role_id')
            ->withPivot(['event_id', 'assigned_by'])
            ->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }
}
