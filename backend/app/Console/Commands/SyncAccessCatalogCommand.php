<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Authorization\Services\AccessCatalogSynchronizer;
use Illuminate\Console\Command;

final class SyncAccessCatalogCommand extends Command
{
    protected $signature = 'ticketos:access-sync';

    protected $description = 'Sync the permission catalog and built-in role templates into the database';

    public function handle(AccessCatalogSynchronizer $synchronizer): int
    {
        $result = $synchronizer->sync();
        $this->info(sprintf('Synced %d permissions and %d role templates.', $result['permissions'], $result['roles']));

        return self::SUCCESS;
    }
}
