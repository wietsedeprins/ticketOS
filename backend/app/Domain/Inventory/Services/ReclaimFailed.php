<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use RuntimeException;

/** Internal: rolls back the savepoint of a reclaim that cannot be honoured. */
final class ReclaimFailed extends RuntimeException {}
