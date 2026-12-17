<?php

declare(strict_types=1);

namespace Tests\Feature\Concurrency;

use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Organizations\Models\Organization;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentWebhookEvent;
use App\Domain\Payments\Models\Refund;
use App\Domain\Tickets\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\BuildsCommerce;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/**
 * Real concurrency for payments: separate PHP processes, each with its own
 * MariaDB connection, released at the same moment. Covers the CLAUDE.md §12
 * regressions "duplicate PSP webhook gives no second ticket issuance" and
 * "no double refunds", with committed data (no wrapping transaction).
 */
#[Group('concurrency')]
final class ParallelPaymentTest extends TestCase
{
    use BuildsCatalog, BuildsCommerce, BuildsTenants;

    private Organization $org;

    private string $goFile;

    protected function setUp(): void
    {
        parent::setUp();
        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh');
            RefreshDatabaseState::$migrated = true;
        }
        $this->truncateAll();
        Notification::fake();
        $this->fakeSandboxWebhooks();
        $this->seedAccessCatalog();
        $this->platformSandboxAccount();
        [$this->org] = $this->createOrganization('Concurrency Org');
        $this->goFile = sys_get_temp_dir().'/ticketos-go-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        @unlink($this->goFile);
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
     * @param  list<array<string, mixed>>  $jobs
     * @return array<string, int> outcome counts
     */
    private function runParallel(array $jobs): array
    {
        $connection = config('database.connections.'.config('database.default'));
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => (string) config('database.default'), 'DB_URL' => '',
            'DB_HOST' => (string) $connection['host'], 'DB_PORT' => (string) $connection['port'], 'DB_DATABASE' => (string) $connection['database'],
            'DB_USERNAME' => (string) $connection['username'], 'DB_PASSWORD' => (string) $connection['password'],
            'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'LOG_LEVEL' => 'error', 'LOG_STACK' => 'stderr_json',
        ]);

        $processes = [];
        foreach ($jobs as $job) {
            $process = proc_open([PHP_BINARY, base_path('tests/Concurrency/payment-worker.php'), $this->goFile, json_encode($job, JSON_THROW_ON_ERROR)],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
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

        $counts = [];
        $slowest = 0.0;
        foreach ($processes as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            $this->assertSame(0, proc_close($process), 'Worker failed: '.$errors);
            $result = json_decode(trim((string) $output), true, flags: JSON_THROW_ON_ERROR);
            $this->assertNotSame('error', $result['outcome'], 'Worker failed: '.($result['error'] ?? ''));
            $label = $result['outcome'].(isset($result['code']) ? ':'.$result['code'] : '');
            $counts[$label] = ($counts[$label] ?? 0) + 1;
            $slowest = max($slowest, (float) $result['ms']);
        }
        ksort($counts);
        fwrite(STDERR, sprintf("\n  [concurrency] %s: %s; slowest %.1f ms\n", $this->name(), json_encode($counts), $slowest));

        return $counts;
    }

    private function paidAtPsp(int $quantity): Order
    {
        [$event, $type] = $this->eventOnSale($this->org, 50);
        $order = $this->orderOf($this->checkout($this->org, $event, [$type->public_id => $quantity])->assertCreated());
        $this->sandboxOutcome($order, 'paid');

        return $order;
    }

    public function test_30_parallel_deliveries_of_the_same_paid_webhook_issue_once(): void
    {
        $order = $this->paidAtPsp(3);
        $webhook = $this->capturedWebhooks[0];

        $counts = $this->runParallel(array_fill(0, 30, ['op' => 'webhook', 'body' => $webhook['body'], 'signature' => $webhook['signature']]));

        $this->assertSame(['accepted' => 1, 'duplicate' => 29], $counts);
        $this->assertSame(1, PaymentWebhookEvent::query()->count());
        $this->assertSame(3, Ticket::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->count());
        $this->assertSame('paid', $order->refresh()->status->value);
        $this->assertSame(1, OrderStatusHistory::query()->where('order_id', $order->id)->where('to_status', 'paid')->count());
    }

    public function test_webhooks_and_status_syncs_racing_issue_once(): void
    {
        $order = $this->paidAtPsp(2);
        $webhook = $this->capturedWebhooks[0];
        $payment = Payment::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->sole();

        $jobs = [];
        foreach (range(1, 40) as $i) {
            $jobs[] = $i % 2 === 0
                ? ['op' => 'sync', 'payment_id' => $payment->id]
                : ['op' => 'webhook', 'body' => $webhook['body'], 'signature' => $webhook['signature']];
        }
        $counts = $this->runParallel($jobs);

        $this->assertSame(20, $counts['synced']);
        $this->assertSame(2, Ticket::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->count());
        $this->assertSame(1, OrderStatusHistory::query()->where('order_id', $order->id)->where('to_status', 'paid')->count());
        // One token per ticket: a second issuance would have minted more.
        $this->assertSame(2, DB::table('ticket_tokens')->join('tickets', 'tickets.id', '=', 'ticket_tokens.ticket_id')->where('tickets.order_id', $order->id)->count());
    }

    public function test_30_parallel_refund_requests_never_exceed_the_payment(): void
    {
        $order = $this->paidAtPsp(2); // 50.00
        $this->deliverWebhooks();
        $this->assertSame('paid', $order->refresh()->status->value);

        $jobs = [];
        foreach (range(1, 30) as $i) {
            $jobs[] = ['op' => 'refund', 'order_id' => $order->id, 'key' => 'parallel-refund-'.$i, 'amount' => 1000];
        }
        $counts = $this->runParallel($jobs);

        $this->assertSame(['refund_requested' => 5, 'refused:refund_exceeds_balance' => 25], $counts);
        $this->assertSame(5000, Payment::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->value('refunded_minor'));
        $this->assertSame(5000, (int) Refund::query()->withoutGlobalScope('tenant')->sum('amount_minor'));
        $this->assertSame(5000, (int) DB::table('sandbox_psp_payments')->value('refunded_minor'));
    }
}
