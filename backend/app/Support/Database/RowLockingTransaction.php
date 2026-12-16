<?php

declare(strict_types=1);

namespace App\Support\Database;

use Closure;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * Runs a transaction whose correctness comes from row locks (SELECT … FOR
 * UPDATE) and conditional updates, at READ COMMITTED isolation.
 *
 * Why not the default REPEATABLE READ: since MariaDB 11.6
 * (innodb_snapshot_isolation=ON) a locking read of a row that another
 * transaction changed after this transaction's snapshot fails with error
 * 1020 "Record has changed since last read". Under heavy contention for the
 * same inventory row that turns most requests into retries. The engine never
 * relies on a snapshot: every decision is taken on locked, latest-committed
 * rows, so READ COMMITTED is the correct level (ADR-0012).
 *
 * SET TRANSACTION only applies to the next transaction, so the retry loop is
 * here (each attempt sets it again) instead of in DB::transaction(). Inside
 * an already open transaction (nesting, tests) the callback runs in a
 * savepoint and the outer isolation level applies.
 */
final class RowLockingTransaction
{
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly ConcurrencyErrorDetector $detector,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Closure $callback, int $attempts = 5): mixed
    {
        $connection = $this->db->connection();

        if ($connection->transactionLevel() > 0) {
            return $connection->transaction($callback);
        }

        for ($attempt = 1; ; $attempt++) {
            $this->readCommitted($connection);

            try {
                return $connection->transaction($callback);
            } catch (Throwable $e) {
                if ($attempt >= $attempts || ! $this->detector->causedByConcurrencyError($e)) {
                    throw $e;
                }
                // Short, jittered back-off before retrying a deadlock/lock conflict.
                usleep(random_int(1_000, 5_000) * $attempt);
            }
        }
    }

    private function readCommitted(ConnectionInterface $connection): void
    {
        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }
    }
}
