<?php

declare(strict_types=1);

namespace App\Infrastructure\Health\Checks;

use App\Infrastructure\Health\HealthCheck;
use Illuminate\Redis\RedisManager;
use RuntimeException;

final class RedisCheck implements HealthCheck
{
    /**
     * @param  list<string>  $connections  Redis connections the app depends on
     */
    public function __construct(
        private readonly RedisManager $redis,
        private readonly array $connections,
    ) {}

    public function name(): string
    {
        return 'redis';
    }

    public function check(): void
    {
        foreach ($this->connections as $connection) {
            $pong = $this->redis->connection($connection)->command('ping');

            // phpredis returns true (or "+PONG" in some modes), predis returns a Status object.
            if ($pong !== true && ! in_array(strtoupper(ltrim((string) $pong, '+')), ['PONG', '1'], true)) {
                throw new RuntimeException("Unexpected PING reply on Redis connection [{$connection}].");
            }
        }
    }
}
