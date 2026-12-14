<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Organizations\Models\DataExport;
use App\Models\User;

final class DataExportPolicy extends TenantPolicy
{
    public function create(?User $user): bool
    {
        return $this->allows(Permission::DATA_EXPORT);
    }

    public function view(?User $user, DataExport $export): bool
    {
        return $this->ownsAndAllows($export, Permission::DATA_EXPORT);
    }
}
