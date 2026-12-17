<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Orders\Models\Order;
use App\Models\User;

/**
 * Orders: members with orders.view (organization-wide or for the order's
 * event), API keys with the orders:read scope (enforced on the route).
 * Cancel and resend need orders.manage; refunds move money and need
 * finance.manage (PermissionCatalog), so cancelling a paid order needs
 * both. None of these are available to API keys in this sprint.
 */
final class OrderPolicy extends TenantPolicy
{
    public function viewAny(?User $user): bool
    {
        return $this->isCredential() || $this->allows(Permission::ORDERS_VIEW) || $this->context()->eventIdsGranting(Permission::ORDERS_VIEW) !== [];
    }

    public function view(?User $user, Order $order): bool
    {
        return $this->owns($order) && ($this->isCredential() || $this->allowsForEvent(Permission::ORDERS_VIEW, $order->event_id));
    }

    public function manage(?User $user, Order $order): bool
    {
        return $this->owns($order) && ! $this->isCredential() && $this->allowsForEvent(Permission::ORDERS_MANAGE, $order->event_id);
    }

    public function refund(?User $user, Order $order): bool
    {
        return $this->owns($order) && ! $this->isCredential() && $this->allows(Permission::FINANCE_MANAGE);
    }

    public function cancel(?User $user, Order $order): bool
    {
        return $this->manage($user, $order) && (! $order->status->isPaid() || $this->refund($user, $order));
    }
}
