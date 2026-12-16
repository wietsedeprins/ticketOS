<?php

declare(strict_types=1);

namespace App\Domain\Ticketing\Models;

use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Ticketing\Enums\ActiveStatus;
use App\Domain\Ticketing\Enums\SalesChannelType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property string $key
 * @property string $name
 * @property SalesChannelType $channel_type
 * @property ActiveStatus $status
 */
class SalesChannel extends Model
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
            'channel_type' => SalesChannelType::class,
            'status' => ActiveStatus::class,
            'settings_json' => 'array',
        ];
    }
}
