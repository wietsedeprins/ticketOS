<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

final readonly class ReadinessReport
{
    /**
     * @param  list<CheckResult>  $results
     */
    public function __construct(public array $results) {}

    /** Ready when every critical dependency is healthy. */
    public function isReady(): bool
    {
        foreach ($this->results as $result) {
            if ($result->critical && ! $result->healthy) {
                return false;
            }
        }

        return true;
    }

    public function status(): string
    {
        if (! $this->isReady()) {
            return 'fail';
        }

        foreach ($this->results as $result) {
            if (! $result->healthy) {
                return 'degraded';
            }
        }

        return 'ok';
    }

    /**
     * @return array<string, array{status: string, critical: bool, duration_ms: float}>
     */
    public function checksToArray(): array
    {
        $checks = [];

        foreach ($this->results as $result) {
            $checks[$result->name] = $result->toArray();
        }

        return $checks;
    }
}
