<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\Correlation\CorrelationId;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Operational probe: proves a worker picks up jobs and that the
 * correlation ID travels from dispatcher to worker via Context.
 */
final class QueueSmokeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $token) {}

    public static function cacheKey(string $token): string
    {
        return "ops:queue-smoke:{$token}";
    }

    public function handle(Cache $cache): void
    {
        $cache->put(self::cacheKey($this->token), [
            'correlation_id' => CorrelationId::current(),
            'processed_at' => now('UTC')->toIso8601ZuluString(),
        ], now()->addMinutes(10));

        Log::info('Queue smoke job processed');
    }
}
