<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

interface HealthCheck
{
    /** Stable identifier shown in the readiness response. */
    public function name(): string;

    /**
     * Must throw on failure. Implementations must not leak hosts,
     * credentials or other internals through the thrown message to clients;
     * the probe only logs it.
     */
    public function check(): void;
}
