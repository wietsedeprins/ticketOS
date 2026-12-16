<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Payments\Services\OrderPayments;
use Illuminate\Console\Command;

/** Closes unpaid orders past their payment deadline (after syncing their payments). */
final class ExpireOrdersCommand extends Command
{
    protected $signature = 'ticketos:orders-expire {--limit=200 : Maximum orders per batch}';

    protected $description = 'Expire unpaid orders past their payment deadline';

    public function handle(OrderPayments $payments): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $total = 0;
        do {
            $expired = $payments->expireDue($limit);
            $total += $expired;
        } while ($expired === $limit);

        $this->info("Expired {$total} order(s).");

        return self::SUCCESS;
    }
}
