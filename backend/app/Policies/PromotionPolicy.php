<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Marketing\Models\Promotion;
use App\Models\User;

final class PromotionPolicy extends TenantPolicy
{
    public function viewAny(?User $user): bool
    {
        return $this->allows(Permission::MARKETING_MANAGE);
    }

    public function view(?User $user, Promotion $promotion): bool
    {
        return $this->ownsAndAllows($promotion, Permission::MARKETING_MANAGE);
    }

    public function create(?User $user): bool
    {
        return $this->allows(Permission::MARKETING_MANAGE);
    }

    public function update(?User $user, Promotion $promotion): bool
    {
        return $this->ownsAndAllows($promotion, Permission::MARKETING_MANAGE);
    }
}
