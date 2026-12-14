<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Models;

use App\Domain\Organizations\Enums\OrganizationStatus;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A tenant. Addressed externally only by public_id.
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $slug
 * @property OrganizationStatus $status
 * @property array<string, mixed>|null $settings_json
 */
#[UseFactory(OrganizationFactory::class)]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, HasUlids;

    protected $guarded = ['*'];

    protected $hidden = ['id', 'created_by'];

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
            'status' => OrganizationStatus::class,
            'settings_json' => 'array',
        ];
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings_json ?? [], $key, $default);
    }

    public function requiresMfa(): bool
    {
        return (bool) $this->setting('security.require_mfa', false);
    }
}
