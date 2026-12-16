<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Payments\Exceptions\ProviderRejected;
use App\Domain\Payments\Sandbox\SandboxPsp;
use Illuminate\Console\Command;

/**
 * Test tool: plays the buyer at the sandbox PSP (same effect as a button on
 * the sandbox checkout page), or expires overdue sandbox payments.
 */
final class SandboxPspCommand extends Command
{
    protected $signature = 'ticketos:sandbox-psp
        {action : complete|expire}
        {ref? : Sandbox payment reference (sbx_tr_...)}
        {outcome? : paid|failed|canceled|pending}';

    protected $description = 'Drive the sandbox payment provider (test environments only)';

    public function handle(SandboxPsp $psp): int
    {
        if (! config('ticketos.payments.sandbox_enabled')) {
            $this->error('The sandbox PSP is disabled in this environment.');

            return self::FAILURE;
        }

        if ($this->argument('action') === 'expire') {
            $this->info('Expired '.$psp->expireDue().' sandbox payment(s).');

            return self::SUCCESS;
        }

        if ($this->argument('action') !== 'complete' || ! is_string($this->argument('ref')) || ! is_string($this->argument('outcome'))) {
            $this->error('Usage: ticketos:sandbox-psp complete <ref> <paid|failed|canceled|pending>');

            return self::INVALID;
        }

        try {
            $payment = $psp->complete($this->argument('ref'), $this->argument('outcome'));
        } catch (ProviderRejected $e) {
            $this->error('Rejected: '.$e->reason);

            return self::FAILURE;
        }

        $this->info("Sandbox payment {$payment->ref} is now {$payment->status}.");

        return self::SUCCESS;
    }
}
