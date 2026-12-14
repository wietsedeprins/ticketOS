<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Authorization\Services\AccessCatalogSynchronizer;
use Illuminate\Database\Seeder;

/**
 * Reference data (permissions + built-in roles). Safe in every environment.
 */
final class AccessCatalogSeeder extends Seeder
{
    public function run(AccessCatalogSynchronizer $synchronizer): void
    {
        $synchronizer->sync();
    }
}
