<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Local/test seed data. Only synthetic data; never real personal data.
 *
 * Sprint 0 has no login or tenant model yet, so there are no test accounts
 * to seed. Sprint 1 adds synthetic organizations, users and roles here.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Refusing to run development seeders in production.');
        }
    }
}
