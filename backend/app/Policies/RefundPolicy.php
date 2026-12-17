<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Payments\Models\Refund;
use App\Models\User;

final class RefundPolicy extends TenantPolicy
{
    public function retry(?User $user, Refund $refund): bool
    {
        return $this->owns($refund) && ! $this->isCredential() && $this->allows(Permission::FINANCE_MANAGE);
    }
}
