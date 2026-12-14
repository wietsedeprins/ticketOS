<?php

declare(strict_types=1);

namespace App\Domain\Organizations\Models;

use App\Domain\Organizations\Enums\DataExportStatus;
use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $organization_id
 * @property string $type
 * @property DataExportStatus $status
 * @property string|null $storage_path
 */
class DataExport extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $guarded = ['*'];

    protected $hidden = ['storage_path'];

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
            'status' => DataExportStatus::class,
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
