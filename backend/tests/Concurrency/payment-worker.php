<?php

/*
| Worker process for the parallel payment tests (tests/Feature/Concurrency/
| ParallelPaymentTest). Same protocol as reserve-worker.php: boot, print
| READY, wait for the go-file, run one operation, print one JSON line.
| Refuses any database whose name does not end in "_testing".
|
| Usage: php payment-worker.php <go-file> <json job>
*/

declare(strict_types=1);

use App\Domain\Audit\ActorType;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Data\RefundInput;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\OrderPayments;
use App\Domain\Payments\Services\RefundService;
use App\Domain\Payments\Services\WebhookIngestor;
use App\Exceptions\ApiException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$goFile, $job] = [$argv[1], json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR)];

if (! str_ends_with((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, "Refusing to run against a non-testing database.\n");
    exit(2);
}

DB::connection()->getPdo();
// Sandbox webhooks this process would send (refund.updated) go nowhere: the
// parent test asserts the database state, not the outbound delivery.
Http::fake();
fwrite(STDOUT, "READY\n");
fflush(STDOUT);

$deadline = microtime(true) + 60;
while (! file_exists($goFile)) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(200);
}

$started = microtime(true);

try {
    $result = match ($job['op']) {
        // Exactly what the webhook controller does with a delivery.
        'webhook' => ['outcome' => $app->make(WebhookIngestor::class)->ingest('sandbox', $job['body'], ['x-sandbox-signature' => $job['signature']])],
        'sync' => (static function () use ($app, $job): array {
            $app->make(OrderPayments::class)->sync(Payment::query()->withoutGlobalScope('tenant')->findOrFail($job['payment_id']));

            return ['outcome' => 'synced'];
        })(),
        'refund' => (static function () use ($app, $job): array {
            $order = Order::query()->withoutGlobalScope('tenant')->findOrFail($job['order_id']);
            $app->make(RefundService::class)->request($order, new RefundInput($job['key'], null, $job['amount'], null, ActorType::System, null));

            return ['outcome' => 'refund_requested'];
        })(),
    };
} catch (ApiException $e) {
    $result = ['outcome' => 'refused', 'code' => $e->errorCode];
} catch (Throwable $e) {
    $result = ['outcome' => 'error', 'error' => $e::class.': '.$e->getMessage()];
}

$result['ms'] = round((microtime(true) - $started) * 1000, 1);
fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR)."\n");
