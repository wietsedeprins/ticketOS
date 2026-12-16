<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Enums;

/**
 * active: inventory is held until expires_at.
 * released: given back by the client before expiry.
 * expired: given back by the server after expires_at.
 * converted: turned into sold inventory by a confirmed order (Sprint 3).
 * Every state other than active is final; leaving active happens exactly
 * once, under a row lock (ReservationService).
 */
enum ReservationStatus: string
{
    case Active = 'active';
    case Released = 'released';
    case Expired = 'expired';
    case Converted = 'converted';
}
