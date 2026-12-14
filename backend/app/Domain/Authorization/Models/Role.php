<?php

declare(strict_types=1);

namespace App\Domain\Authorization\Models;

use App\Domain\Authorization\PermissionCatalog;
use App\Domain\Organizations\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Platform roles and organization role templates have organization_id NULL
 * and is_system true. Custom roles belong to exactly one organization.
 *
 * Deliberately not using the BelongsToOrganization global scope: templates
 * (organization_id NULL) must stay visible inside a tenant context. Use
 * assignableIn() for tenant-safe queries.
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $organization_id
 * @property string $key
 * @property string $name
 * @property string $scope_type
 * @property bool $is_system
 */
class Role extends Model
{
    use HasUlids;

    protected $guarded = ['*'];

    protected $hidden = ['id', 'organization_id', 'organization_scope', 'pivot'];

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
        return ['is_system' => 'boolean'];
    }

    /**
     * @return BelongsToMany<AccessPermission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(AccessPermission::class, 'role_permissions', 'role_id', 'permission_id');
    }

    /**
     * Organization roles usable in the given organization: the built-in
     * templates plus that organization's own custom roles.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAssignableIn(Builder $query, Organization $organization): void
    {
        $query->where('scope_type', PermissionCatalog::SCOPE_ORGANIZATION)
            ->where(static function (Builder $q) use ($organization): void {
                $q->whereNull('organization_id')->orWhere('organization_id', $organization->id);
            });
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePlatform(Builder $query): void
    {
        $query->where('scope_type', PermissionCatalog::SCOPE_PLATFORM)->whereNull('organization_id');
    }

    public function isCustom(): bool
    {
        return $this->organization_id !== null;
    }
}
