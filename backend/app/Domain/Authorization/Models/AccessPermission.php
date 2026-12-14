<?php

declare(strict_types=1);

namespace App\Domain\Authorization\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A row of the permissions table (synced from PermissionCatalog). Named
 * AccessPermission to avoid confusion with the App\Domain\Authorization\Permission
 * key constants.
 *
 * @property int $id
 * @property string $key
 * @property string $description
 * @property string $scope_type
 * @property bool $event_scopable
 * @property bool $staff_only
 */
class AccessPermission extends Model
{
    protected $table = 'permissions';

    protected $guarded = ['*'];

    protected $hidden = ['id', 'pivot', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['event_scopable' => 'boolean', 'staff_only' => 'boolean'];
    }
}
