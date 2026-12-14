<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\SupportAccess\Services\SupportSessionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ExpireSupportSessionsCommand extends Command
{
    protected $signature = 'ticketos:support-expire';

    protected $description = 'Close support sessions whose expiry has passed (audited)';

    public function handle(SupportSessionService $sessions): int
    {
        $closed = DB::transaction(static fn (): int => $sessions->expireStale());
        $this->info("Expired {$closed} support session(s).");

        return self::SUCCESS;
    }
}
