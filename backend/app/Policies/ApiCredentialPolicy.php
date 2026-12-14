<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Access\Permission;
use App\Domain\ApiCredentials\Models\ApiCredential;
use App\Models\User;

final class ApiCredentialPolicy extends TenantPolicy
{
    public function viewAny(?User $user): bool
    {
        return $this->allows(Permission::API_CREDENTIALS_VIEW);
    }

    public function create(?User $user): bool
    {
        return $this->allows(Permission::API_CREDENTIALS_MANAGE);
    }

    public function manage(?User $user, ApiCredential $credential): bool
    {
        return $this->ownsAndAllows($credential, Permission::API_CREDENTIALS_MANAGE);
    }
}
