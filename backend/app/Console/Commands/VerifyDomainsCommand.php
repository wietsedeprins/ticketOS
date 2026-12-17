<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Storefront\DomainStatus;
use App\Domain\Storefront\Models\OrganizationDomain;
use App\Domain\Storefront\Services\DomainService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Re-checks the TXT verification of pending and verified custom domains. */
final class VerifyDomainsCommand extends Command
{
    protected $signature = 'ticketos:domains-verify {--limit=100}';

    protected $description = 'Check DNS verification records of custom webshop domains';

    public function handle(DomainService $domains): int
    {
        $due = OrganizationDomain::query()->withoutGlobalScope('tenant')
            ->whereIn('status', [DomainStatus::Pending, DomainStatus::Verified, DomainStatus::Failed])
            ->where(static fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', Carbon::now()->subMinutes(10)))
            ->orderBy('last_checked_at')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        foreach ($due as $domain) {
            $domains->verify($domain);
        }
        $this->info("Checked {$due->count()} domain(s).");

        return self::SUCCESS;
    }
}
