<?php

declare(strict_types=1);

namespace Tests\Feature\Ops;

use App\Console\Commands\SchedulerHeartbeatCommand;
use App\Jobs\QueueSmokeJob;
use App\Support\Correlation\CorrelationId;
use App\Support\Logging\ConfigureJsonLogging;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Monolog\Handler\StreamHandler;
use Tests\TestCase;

final class QueueAndLoggingTest extends TestCase
{
    public function test_queue_smoke_command_succeeds_and_propagates_correlation_id(): void
    {
        // phpunit.xml uses the sync queue, so the job runs in-process and
        // its Context is dehydrated/hydrated exactly as on a real worker.
        $this->artisan('ticketos:queue-smoke', ['--timeout' => 2])
            ->expectsOutputToContain('Queue OK')
            ->assertSuccessful();
    }

    /**
     * Pushes to the real Redis queue and inspects the raw payload a worker
     * would receive.
     */
    public function test_redis_job_payload_carries_correlation_id(): void
    {
        CorrelationId::set('payload-correlation-1');
        $queueName = 'test-payload-'.Str::uuid();

        $connection = app('queue')->connection('redis');
        $connection->pushOn($queueName, new QueueSmokeJob('t'));
        $job = $connection->pop($queueName);

        $this->assertNotNull($job, 'Job was not pushed to Redis.');
        $payload = json_decode($job->getRawBody(), true, flags: JSON_THROW_ON_ERROR);
        $job->delete();

        // Laravel stores each Context value PHP-serialized in the payload.
        $stored = $payload['illuminate:log:context']['data']['correlation_id'] ?? null;
        $this->assertIsString($stored);
        $this->assertSame('payload-correlation-1', unserialize($stored, ['allowed_classes' => false]));
    }

    public function test_scheduler_heartbeat_records_timestamp(): void
    {
        $this->artisan('ticketos:scheduler-heartbeat')->assertSuccessful();

        $this->assertNotNull(Cache::get(SchedulerHeartbeatCommand::CACHE_KEY));
    }

    public function test_json_log_lines_contain_metadata_and_no_secrets(): void
    {
        $stream = fopen('php://memory', 'w+');
        $this->assertIsResource($stream);

        config(['logging.channels.json_test' => [
            'driver' => 'monolog',
            'handler' => StreamHandler::class,
            'handler_with' => ['stream' => $stream],
            'tap' => [ConfigureJsonLogging::class],
            'level' => 'debug',
        ]]);

        CorrelationId::set('log-correlation-0001');
        Log::channel('json_test')->warning('Payment attempt', ['password' => 'p@ss', 'order' => 'ORD-1', 'nested' => ['api_token' => 'tok']]);

        rewind($stream);
        $line = trim((string) stream_get_contents($stream));
        $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('Payment attempt', $record['message']);
        $this->assertSame('WARNING', $record['level_name']);
        $this->assertSame('ORD-1', $record['context']['order']);
        $this->assertSame('[REDACTED]', $record['context']['password']);
        $this->assertSame('[REDACTED]', $record['context']['nested']['api_token']);
        $this->assertSame('log-correlation-0001', $record['extra']['correlation_id']);
        $this->assertSame('testing', $record['extra']['environment']);
        $this->assertArrayHasKey('datetime', $record);
        $this->assertStringNotContainsString('p@ss', $line);
    }
}
