<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Payments\Services\OrderPayments;
use App\Domain\Payments\Services\RefundService;
use Illuminate\Console\Command;

/**
 * Safety net for missed or delayed webhooks: asks the provider for the
 * status of payments and refunds still in progress (CLAUDE.md §7).
 */
final class SyncPaymentsCommand extends Command
{
    protected $signature = 'ticketos:payments-sync';

    protected $description = 'Fetch the provider status of payments and refunds in progress';

    public function handle(OrderPayments $payments, RefundService $refunds): int
    {
        $p = $payments->syncDue();
        $r = $refunds->syncDue();
        $this->info("Synced {$p} payment(s) and {$r} refund(s).");

        return self::SUCCESS;
    }
}
