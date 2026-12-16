<?php

/*
| Worker process for the parallel inventory tests (tests/Feature/Concurrency).
|
| Each worker boots the real application in its own PHP process with its own
| database connection, prints "READY", waits for the shared start barrier
| (a go-file) and then performs exactly one engine operation. The result is
| printed as one JSON line. Only the test database is ever used: the parent
| test passes the connection settings and the worker refuses any database
| whose name does not end in "_testing".
|
| Usage: php reserve-worker.php <go-file> <json job>
*/

declare(strict_types=1);

use App\Domain\Audit\ActorType;
use App\Domain\Events\Models\Event;
use App\Domain\Inventory\Data\ReservationActor;
use App\Domain\Inventory\Data\ReservationRequest;
use App\Domain\Inventory\Models\Reservation;
use App\Domain\Inventory\Services\ReservationService;
use App\Domain\Ticketing\Models\SalesChannel;
use App\Exceptions\ApiException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$goFile, $job] = [$argv[1], json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR)];

if (! str_ends_with((string) DB::connection()->getDatabaseName(), '_testing')) {
    fwrite(STDERR, "Refusing to run against a non-testing database.\n");
    exit(2);
}

// Open the connection before the barrier so connecting does not skew the start.
DB::connection()->getPdo();
fwrite(STDOUT, "READY\n");
fflush(STDOUT);

$deadline = microtime(true) + 60;
while (! file_exists($goFile)) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(200);
}

$service = $app->make(ReservationService::class);
$started = microtime(true);

try {
    $result = match ($job['op']) {
        'reserve' => (static function () use ($service, $job): array {
            $outcome = $service->reserve(new ReservationRequest(
                Event::query()->withoutGlobalScope('tenant')->findOrFail($job['event_id']),
                SalesChannel::query()->withoutGlobalScope('tenant')->findOrFail($job['channel_id']),
                $job['items'],
                new ReservationActor(ActorType::System),
                $job['key'],
                $job['promotion'] ?? null,
            ));

            return ['outcome' => $outcome->replayed ? 'replayed' : 'reserved', 'reservation' => $outcome->reservation->public_id];
        })(),
        'release' => ['outcome' => 'finished', 'status' => $service->release(Reservation::query()->withoutGlobalScope('tenant')->findOrFail($job['reservation_id']))->status->value],
        'convert' => ['outcome' => 'finished', 'status' => $service->convert(Reservation::query()->withoutGlobalScope('tenant')->findOrFail($job['reservation_id']))->status->value],
        'expire' => ['outcome' => 'expired', 'count' => $service->expireDue()],
    };
} catch (ApiException $e) {
    $result = ['outcome' => 'refused', 'code' => $e->errorCode];
} catch (Throwable $e) {
    // Anything else (deadlock not recovered, constraint violation, logic error) fails the test.
    $result = ['outcome' => 'error', 'error' => $e::class.': '.$e->getMessage()];
}

$result['ms'] = round((microtime(true) - $started) * 1000, 1);
fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR)."\n");
