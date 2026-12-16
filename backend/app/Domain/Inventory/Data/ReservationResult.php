<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Data;

use App\Domain\Inventory\Models\Reservation;

/** $replayed: the idempotency key was seen before; the original reservation is returned. */
final readonly class ReservationResult
{
    public function __construct(
        public Reservation $reservation,
        public bool $replayed,
    ) {}
}
