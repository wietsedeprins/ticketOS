<?php

declare(strict_types=1);

namespace App\Domain\Events\Enums;

/**
 * Publication and sales status of an event (PRD §4.2). Transitions only go
 * through EventLifecycle, which consults allowedTransitions().
 *
 * Only `published` events accept new reservations. sold_out is set by the
 * organizer (e.g. to show "sold out" while keeping a waiting list); actual
 * availability always comes from the inventory.
 */
enum EventStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case SalesPaused = 'sales_paused';
    case SoldOut = 'sold_out';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Scheduled, self::Published, self::Cancelled],
            self::Scheduled => [self::Draft, self::Published, self::Cancelled],
            self::Published => [self::SalesPaused, self::SoldOut, self::Completed, self::Cancelled],
            self::SalesPaused => [self::Published, self::SoldOut, self::Completed, self::Cancelled],
            self::SoldOut => [self::Published, self::SalesPaused, self::Completed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function acceptsReservations(): bool
    {
        return $this === self::Published;
    }

    public function isFinal(): bool
    {
        return $this === self::Completed || $this === self::Cancelled;
    }

    /** Whether the event is (or was) visible to buyers. */
    public function isPublic(): bool
    {
        return in_array($this, [self::Published, self::SalesPaused, self::SoldOut, self::Completed], true);
    }
}
