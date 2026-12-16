<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Authorization\Permission;
use App\Domain\Events\Models\Event;
use App\Models\User;

/**
 * Event permissions are event-scopable: a member can be event manager or
 * seller for one event only. Child resources (ticket types, zones, price
 * rules, availability) are authorized through their event.
 */
final class EventPolicy extends TenantPolicy
{
    /** Listing is filtered per event for members with only event-scoped grants (EventController). */
    public function viewAny(?User $user): bool
    {
        return $this->context()->isInitialized();
    }

    public function view(?User $user, Event $event): bool
    {
        return $this->owns($event) && ($this->isCredential() || $this->allowsForEvent(Permission::EVENTS_VIEW, $event->id));
    }

    /** Creating events needs the organization-wide permission. */
    public function create(?User $user): bool
    {
        return $this->isCredential() || $this->allows(Permission::EVENTS_MANAGE);
    }

    public function manage(?User $user, Event $event): bool
    {
        return $this->owns($event) && ($this->isCredential() || $this->allowsForEvent(Permission::EVENTS_MANAGE, $event->id));
    }

    public function sell(?User $user, Event $event): bool
    {
        return $this->owns($event) && ($this->isCredential() || $this->allowsForEvent(Permission::TICKETS_SELL, $event->id));
    }
}
