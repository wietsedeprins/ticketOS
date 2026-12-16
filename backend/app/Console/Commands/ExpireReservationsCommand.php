<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Inventory\Services\ReservationService;
use Illuminate\Console\Command;

/**
 * Gives the stock of overdue reservations back. Safe to run in parallel with
 * itself and with lazy expiry: every reservation is released exactly once.
 */
final class ExpireReservationsCommand extends Command
{
    protected $signature = 'ticketos:reservations-expire {--limit= : Maximum reservations per batch}';

    protected $description = 'Expire reservations past their expiry and release their inventory';

    public function handle(ReservationService $reservations): int
    {
        // At least 1: a zero limit would never make progress and loop forever.
        $limit = max(1, (int) ($this->option('limit') ?? config('ticketos.inventory.expire_batch_size')));
        $total = 0;

        // Keep going while full batches come back, so a backlog drains in one run.
        do {
            $expired = $reservations->expireDue($limit);
            $total += $expired;
        } while ($expired === $limit);

        $this->info("Expired {$total} reservation(s).");

        return self::SUCCESS;
    }
}
