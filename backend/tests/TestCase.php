<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->guardAgainstNonTestDatabase();
    }

    /**
     * RefreshDatabase wipes the schema. Refuse to run when the configured
     * database is not a dedicated *_testing database.
     */
    private function guardAgainstNonTestDatabase(): void
    {
        $connection = DB::connection();
        $database = (string) $connection->getDatabaseName();

        if ($connection->getDriverName() !== 'sqlite' && ! str_ends_with($database, '_testing')) {
            throw new RuntimeException("Refusing to run tests against non-test database [{$database}].");
        }
    }
}
