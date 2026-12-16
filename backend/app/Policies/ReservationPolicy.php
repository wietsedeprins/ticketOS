<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Inventory\Models\Reservation;
use App\Models\User;

/**
 * Sellers (box office staff, partners' API keys) see and release only their
 * own reservations; order viewers/managers see every reservation of the
 * events they hold that permission for.
 */
final class ReservationPolicy extends TenantPolicy
{
    public function view(?User $user, Reservation $reservation): bool
    {
        return $this->owns($reservation)
            && ($this->isOwnReservation($reservation)
                || $this->allowsForEvent(Permission::ORDERS_VIEW, $reservation->event_id));
    }

    public function release(?User $user, Reservation $reservation): bool
    {
        return $this->owns($reservation)
            && ($this->isOwnReservation($reservation)
                || $this->allowsForEvent(Permission::ORDERS_MANAGE, $reservation->event_id));
    }

    private function isOwnReservation(Reservation $reservation): bool
    {
        $context = $this->context();
        $credential = $context->credential();

        if ($credential !== null) {
            return $reservation->api_credential_id === $credential->id;
        }

        return $context->user() !== null
            && $context->supportSession() === null
            && $reservation->created_by_user_id === $context->user()->id
            && $this->allowsForEvent(Permission::TICKETS_SELL, $reservation->event_id);
    }
}
