<?php

declare(strict_types=1);

namespace Tests\Feature\Concurrency;

use App\Domain\Events\Models\Event;
use App\Domain\Inventory\Models\Reservation;
use App\Domain\Marketing\Services\PromotionService;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Ticketing\Models\SalesChannel;
use App\Domain\Ticketing\Models\TicketType;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/**
 * Real concurrency: 50–100 separate PHP processes, each with its own
 * MariaDB connection, hit the reservation engine at the same moment (start
 * barrier). No transaction wrapping: data is committed so every worker sees
 * it, and the database is truncated before and after each test.
 *
 * The invariant reserved + sold <= total is checked after every scenario,
 * next to exact counts of granted and refused requests.
 */
#[Group('concurrency')]
final class ParallelReservationTest extends TestCase
{
    use BuildsCatalog, BuildsTenants;

    private Organization $org;

    private SalesChannel $channel;

    private string $goFile;

    protected function setUp(): void
    {
        parent::setUp();

        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh');
            RefreshDatabaseState::$migrated = true;
        }
        $this->truncateAll();

        $this->seedAccessCatalog();
        [$this->org] = $this->createOrganization('Concurrency Org');
        $this->channel = SalesChannel::query()->withoutGlobalScope('tenant')->where('organization_id', $this->org->id)->where('key', 'partner_api')->firstOrFail();
        $this->goFile = sys_get_temp_dir().'/ticketos-go-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        @unlink($this->goFile);
        // Leave nothing committed behind for the transactional tests.
        $this->truncateAll();
        parent::tearDown();
    }

    private function truncateAll(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if ($table !== 'migrations') {
                DB::table($table)->truncate();
            }
        }
        Schema::enableForeignKeyConstraints();
    }

    /**
     * Starts one process per job, waits until all are READY, releases them
     * at once and returns their JSON results.
     *
     * @param  list<array<string, mixed>>  $jobs
     * @return list<array<string, mixed>>
     */
    private function runParallel(array $jobs): array
    {
        $connection = config('database.connections.'.config('database.default'));
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => (string) config('database.default'), 'DB_URL' => '',
            'DB_HOST' => (string) $connection['host'], 'DB_PORT' => (string) $connection['port'], 'DB_DATABASE' => (string) $connection['database'],
            'DB_USERNAME' => (string) $connection['username'], 'DB_PASSWORD' => (string) $connection['password'],
            'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'LOG_LEVEL' => 'error', 'LOG_STACK' => 'stderr_json',
        ]);

        $processes = [];
        foreach ($jobs as $job) {
            $process = proc_open(
                [PHP_BINARY, base_path('tests/Concurrency/reserve-worker.php'), $this->goFile, json_encode($job, JSON_THROW_ON_ERROR)],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
                $env,
            );
            if (! is_resource($process)) {
                throw new RuntimeException('Could not start worker.');
            }
            $processes[] = [$process, $pipes];
        }

        foreach ($processes as [, $pipes]) {
            $line = fgets($pipes[1]);
            if ($line !== "READY\n") {
                throw new RuntimeException('Worker did not start: '.$line.stream_get_contents($pipes[2]));
            }
        }

        touch($this->goFile);

        $results = [];
        foreach ($processes as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            $exit = proc_close($process);
            $this->assertSame(0, $exit, 'Worker exited with '.$exit.': '.$errors);
            $results[] = json_decode(trim((string) $output), true, flags: JSON_THROW_ON_ERROR);
        }

        return $results;
    }

    /**
     * @param  list<array<string, mixed>>  $results
     * @return array<string, int>
     */
    private function tally(array $results): array
    {
        $counts = [];
        foreach ($results as $result) {
            $label = $result['outcome'].(isset($result['code']) ? ':'.$result['code'] : '');
            $counts[$label] = ($counts[$label] ?? 0) + 1;
            $this->assertNotSame('error', $result['outcome'], 'Worker failed: '.($result['error'] ?? ''));
        }
        ksort($counts);
        fwrite(STDERR, sprintf("\n  [concurrency] %s: %s; slowest %.1f ms\n", $this->name(), json_encode($counts), max(array_column($results, 'ms'))));

        return $counts;
    }

    private function assertInvariant(TicketType ...$types): void
    {
        foreach ($types as $type) {
            $row = DB::table('inventory')->where('ticket_type_id', $type->id)->first();
            $this->assertGreaterThanOrEqual(0, $row->reserved_quantity);
            $this->assertLessThanOrEqual($row->total_quantity, $row->reserved_quantity + $row->sold_quantity, "Oversold {$type->code}");

            // reserved_quantity equals the sum of the active reservations' items.
            $held = (int) DB::table('reservation_items')->join('reservations', 'reservations.id', '=', 'reservation_items.reservation_id')
                ->where('reservation_items.ticket_type_id', $type->id)->where('reservations.status', 'active')->sum('reservation_items.quantity');
            $this->assertSame($held, (int) $row->reserved_quantity, "Reserved counter of {$type->code} drifted from the reservations");
        }
    }

    /**
     * @param  array<int, int>  $items  ticket type id => quantity (public ids are resolved here)
     * @return array<string, mixed>
     */
    private function reserveJob(Event $event, array $items, string $key, ?string $promotion = null): array
    {
        $byPublicId = [];
        foreach ($items as $id => $quantity) {
            $byPublicId[(string) TicketType::query()->withoutGlobalScope('tenant')->whereKey($id)->value('public_id')] = $quantity;
        }

        return ['op' => 'reserve', 'event_id' => $event->id, 'channel_id' => $this->channel->id, 'items' => $byPublicId, 'key' => $key, 'promotion' => $promotion];
    }

    public function test_100_parallel_buyers_for_10_tickets(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 10);

        $jobs = [];
        foreach (range(1, 100) as $i) {
            $jobs[] = $this->reserveJob($event, [$type->id => 1], 'last-ticket-'.$i);
        }
        $counts = $this->tally($this->runParallel($jobs));

        $this->assertSame(['refused:inventory_unavailable' => 90, 'reserved' => 10], $counts);
        $this->assertSame(['total' => 10, 'reserved' => 10, 'sold' => 0], $this->stock($type));
        $this->assertSame(10, Reservation::query()->withoutGlobalScope('tenant')->count());
        $this->assertInvariant($type);
    }

    public function test_60_parallel_buyers_of_2_for_25_tickets(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 25);

        $jobs = [];
        foreach (range(1, 60) as $i) {
            $jobs[] = $this->reserveJob($event, [$type->id => 2], 'pair-'.$i);
        }
        $counts = $this->tally($this->runParallel($jobs));

        // 12 pairs fit (24 tickets); one ticket stays, a pair never splits.
        $this->assertSame(['refused:inventory_unavailable' => 48, 'reserved' => 12], $counts);
        $this->assertSame(['total' => 25, 'reserved' => 24, 'sold' => 0], $this->stock($type));
        $this->assertInvariant($type);
    }

    public function test_multi_item_orders_in_opposite_order_do_not_deadlock_or_oversell(): void
    {
        $event = $this->makeEvent($this->org);
        $a = $this->makeTicketType($this->org, $event, ['capacity' => 30]);
        $b = $this->makeTicketType($this->org, $event, ['capacity' => 30]);
        $event = $this->publish($this->org, $event);

        $jobs = [];
        foreach (range(1, 80) as $i) {
            // PHP keeps insertion order: half the workers list B before A.
            $items = $i % 2 === 0 ? [$a->id => 1, $b->id => 1] : [$b->id => 1, $a->id => 1];
            $jobs[] = $this->reserveJob($event, $items, 'combo-'.$i);
        }
        $counts = $this->tally($this->runParallel($jobs));

        $this->assertSame(['refused:inventory_unavailable' => 50, 'reserved' => 30], $counts);
        $this->assertSame(30, $this->stock($a)['reserved']);
        $this->assertSame(30, $this->stock($b)['reserved']);
        $this->assertInvariant($a, $b);
    }

    public function test_50_parallel_retries_with_one_idempotency_key_create_one_reservation(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 100);

        $jobs = array_fill(0, 50, $this->reserveJob($event, [$type->id => 3], 'same-key-retry'));
        $results = $this->runParallel($jobs);
        $counts = $this->tally($results);

        $this->assertSame(['replayed' => 49, 'reserved' => 1], $counts);
        $this->assertCount(1, array_unique(array_column($results, 'reservation')));
        $this->assertSame(['total' => 100, 'reserved' => 3, 'sold' => 0], $this->stock($type));
        $this->assertSame(1, Reservation::query()->withoutGlobalScope('tenant')->count());
        $this->assertInvariant($type);
    }

    public function test_promotion_usage_limit_holds_under_contention(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 100);
        app(PromotionService::class)->create($this->ownerContext($this->org), [
            'code' => 'FIRST5', 'name' => 'First five', 'discount_type' => 'percentage', 'discount_value' => 2000, 'usage_limit' => 5,
        ], null, []);

        $jobs = [];
        foreach (range(1, 50) as $i) {
            $jobs[] = $this->reserveJob($event, [$type->id => 1], 'promo-'.$i, 'FIRST5');
        }
        $counts = $this->tally($this->runParallel($jobs));

        $this->assertSame(['refused:promotion_exhausted' => 45, 'reserved' => 5], $counts);
        $this->assertSame(5, (int) DB::table('promotions')->value('usage_count'));
        // A refused promotion rolls back the stock it had taken.
        $this->assertSame(5, $this->stock($type)['reserved']);
        $this->assertInvariant($type);
    }

    public function test_expiry_release_and_convert_racing_finish_each_reservation_once(): void
    {
        [$event, $type] = $this->eventOnSale($this->org, 40);
        app(PromotionService::class)->create($this->ownerContext($this->org), [
            'code' => 'RACE', 'name' => 'Race', 'discount_type' => 'percentage', 'discount_value' => 1000,
        ], null, []);

        $reservations = [];
        foreach (range(1, 30) as $i) {
            $reservations[] = $this->runReserveInline($event, $type, 'race-'.$i);
        }
        $this->assertSame(30, $this->stock($type)['reserved']);
        $this->assertSame(30, (int) DB::table('promotions')->value('usage_count'));
        // All holds are overdue now.
        DB::table('reservations')->update(['expires_at' => now()->subMinute()]);

        $jobs = [];
        foreach (range(1, 20) as $i) {
            $jobs[] = ['op' => 'expire'];
        }
        foreach ($reservations as $id) {
            $jobs[] = ['op' => 'release', 'reservation_id' => $id];
            $jobs[] = ['op' => 'convert', 'reservation_id' => $id];
        }
        shuffle($jobs);
        $results = $this->runParallel($jobs);
        $counts = $this->tally($results);

        // Overdue holds can never be converted; every path agrees on "expired".
        $this->assertSame(30, $counts['refused:reservation_not_active'] ?? 0);
        $this->assertSame(['total' => 40, 'reserved' => 0, 'sold' => 0], $this->stock($type));
        $this->assertSame(30, Reservation::query()->withoutGlobalScope('tenant')->where('status', 'expired')->whereNotNull('expired_at')->count());
        $this->assertSame(0, (int) DB::table('promotions')->value('usage_count'));
        $expiredByCommand = array_sum(array_column(array_filter($results, static fn (array $r): bool => $r['outcome'] === 'expired'), 'count'));
        $this->assertLessThanOrEqual(30, $expiredByCommand);
        $this->assertInvariant($type);
    }

    private function runReserveInline(Event $event, TicketType $type, string $key): int
    {
        $job = $this->reserveJob($event, [$type->id => 1], $key, 'RACE');
        $result = $this->runParallel([$job])[0];
        $this->assertSame('reserved', $result['outcome'], json_encode($result));

        return (int) Reservation::query()->withoutGlobalScope('tenant')->where('public_id', $result['reservation'])->value('id');
    }
}
