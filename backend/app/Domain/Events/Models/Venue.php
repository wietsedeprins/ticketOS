<?php

declare(strict_types=1);

namespace App\Domain\Events\Models;

use App\Domain\Events\Enums\RecordStatus;
use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property string $name
 * @property string|null $address_line1
 * @property string|null $address_line2
 * @property string|null $postal_code
 * @property string|null $city
 * @property string $country_code
 * @property string $timezone
 * @property int|null $capacity
 * @property RecordStatus $status
 */
class Venue extends Model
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
            'status' => RecordStatus::class,
            'capacity' => 'integer',
            'metadata_json' => 'array',
        ];
    }
}
