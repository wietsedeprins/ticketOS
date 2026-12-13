<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

use Illuminate\Support\Facades\Log;
use Throwable;

final class ReadinessProbe
{
    /**
     * @param  list<HealthCheck>  $checks
     * @param  list<string>  $criticalChecks  names of checks that block readiness
     */
    public function __construct(
        private readonly array $checks,
        private readonly array $criticalChecks,
    ) {}

    public function run(): ReadinessReport
    {
        $results = [];

        foreach ($this->checks as $check) {
            $start = hrtime(true);
            $healthy = true;

            try {
                $check->check();
            } catch (Throwable $e) {
                $healthy = false;
                Log::warning('Readiness check failed', [
                    'check' => $check->name(),
                    'exception' => $e::class,
                    'error' => $e->getMessage(),
                ]);
            }

            $results[] = new CheckResult(
                name: $check->name(),
                healthy: $healthy,
                critical: in_array($check->name(), $this->criticalChecks, true),
                durationMs: (hrtime(true) - $start) / 1_000_000,
            );
        }

        return new ReadinessReport($results);
    }
}
