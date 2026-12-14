<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Models;

use App\Domain\Authorization\Models\Role;
use App\Domain\Organizations\Enums\InvitationStatus;
use App\Domain\Organizations\Enums\MembershipKind;
use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property string $email
 * @property MembershipKind $kind
 * @property InvitationStatus $status
 * @property Carbon $expires_at
 */
class Invitation extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $table = 'organization_invitations';

    protected $guarded = ['*'];

    protected $hidden = ['token_hash'];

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
            'status' => InvitationStatus::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'organization_invitation_roles', 'invitation_id', 'role_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /** Pending and not yet expired. */
    public function isOpen(): bool
    {
        return $this->status === InvitationStatus::Pending && ! $this->isExpired();
    }

    public function displayStatus(): string
    {
        return $this->status === InvitationStatus::Pending && $this->isExpired() ? 'expired' : $this->status->value;
    }
}
