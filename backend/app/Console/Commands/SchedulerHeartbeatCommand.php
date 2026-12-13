<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Log;

final class SchedulerHeartbeatCommand extends Command
{
    public const CACHE_KEY = 'ops:scheduler:last-heartbeat';

    protected $signature = 'ticketos:scheduler-heartbeat';

    protected $description = 'Record that the scheduler is running (used by ops/monitoring)';

    public function handle(Cache $cache): int
    {
        $now = now('UTC')->toIso8601ZuluString();
        $cache->forever(self::CACHE_KEY, $now);
        Log::info('Scheduler heartbeat', ['at' => $now]);

        return self::SUCCESS;
    }
}
