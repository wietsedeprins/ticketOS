<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

final readonly class CheckResult
{
    public function __construct(
        public string $name,
        public bool $healthy,
        public bool $critical,
        public float $durationMs,
    ) {}

    /**
     * @return array{status: string, critical: bool, duration_ms: float}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->healthy ? 'ok' : 'fail',
            'critical' => $this->critical,
            'duration_ms' => round($this->durationMs, 2),
        ];
    }
}
