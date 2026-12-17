<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Models\User;

/**
 * Payment routing and accounts are finance settings: viewing needs
 * finance.view, changing them finance.manage. Platform accounts (route A)
 * are managed by the platform, never through the tenant API.
 */
final class PaymentAccountPolicy extends TenantPolicy
{
    public function viewAny(?User $user): bool
    {
        return $this->allows(Permission::FINANCE_VIEW);
    }

    public function create(?User $user): bool
    {
        return $this->allows(Permission::FINANCE_MANAGE);
    }

    public function updateSettings(?User $user): bool
    {
        return $this->allows(Permission::FINANCE_MANAGE);
    }
}
