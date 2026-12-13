<?php

declare(strict_types=1);

namespace App\Infrastructure\Health\Checks;

use App\Infrastructure\Health\HealthCheck;
use Illuminate\Database\DatabaseManager;
use RuntimeException;

final class DatabaseCheck implements HealthCheck
{
    public function __construct(private readonly DatabaseManager $db) {}

    public function name(): string
    {
        return 'database';
    }

    public function check(): void
    {
        $value = $this->db->connection()->selectOne('SELECT 1 AS ok');

        if ((int) ($value->ok ?? 0) !== 1) {
            throw new RuntimeException('Unexpected database probe result.');
        }
    }
}
