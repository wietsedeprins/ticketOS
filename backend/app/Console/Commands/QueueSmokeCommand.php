<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\QueueSmokeJob;
use App\Support\Correlation\CorrelationId;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;

final class QueueSmokeCommand extends Command
{
    protected $signature = 'ticketos:queue-smoke {--timeout=30 : Seconds to wait for a worker}';

    protected $description = 'Dispatch a probe job and wait until a queue worker has processed it';

    public function handle(Cache $cache): int
    {
        $correlationId = CorrelationId::currentOrCreate();
        $token = (string) Str::uuid();

        QueueSmokeJob::dispatch($token);
        $this->line("Dispatched probe job (correlation_id={$correlationId}). Waiting for a worker...");

        $deadline = microtime(true) + max(1, (int) $this->option('timeout'));

        do {
            $result = $cache->get(QueueSmokeJob::cacheKey($token));

            if (is_array($result)) {
                if (($result['correlation_id'] ?? null) !== $correlationId) {
                    $this->error('Job processed, but the correlation ID was not propagated.');

                    return self::FAILURE;
                }

                $this->info("Queue OK: processed at {$result['processed_at']} with matching correlation ID.");

                return self::SUCCESS;
            }

            usleep(250_000);
        } while (microtime(true) < $deadline);

        $this->error('Timed out: no worker processed the probe job.');

        return self::FAILURE;
    }
}
