<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Infrastructure\Health\HealthCheck;
use App\Infrastructure\Health\ReadinessProbe;
use RuntimeException;
use Tests\TestCase;

final class HealthEndpointTest extends TestCase
{
    public function test_liveness_returns_ok_envelope(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.api_version', 'v1')
            ->assertJsonStructure(['data' => ['status', 'service', 'api_version', 'time'], 'meta' => ['correlation_id']]);

        $this->assertSame($response->headers->get('X-Correlation-ID'), $response->json('meta.correlation_id'));
    }

    /**
     * Runs the real probe against the real MariaDB and Redis services.
     */
    public function test_readiness_checks_real_database_and_redis(): void
    {
        $response = $this->getJson('/api/v1/health/ready');

        $response->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.checks.database.status', 'ok')
            ->assertJsonPath('data.checks.redis.status', 'ok')
            ->assertJsonPath('data.checks.storage.status', 'ok');
    }

    public function test_readiness_returns_503_without_leaking_internals_when_critical_dependency_fails(): void
    {
        $this->app->bind(ReadinessProbe::class, fn () => new ReadinessProbe([
            new class implements HealthCheck
            {
                public function name(): string
                {
                    return 'database';
                }

                public function check(): void
                {
                    throw new RuntimeException('SQLSTATE[HY000] [2002] Connection refused (host=db-internal password=hunter2)');
                }
            },
        ], ['database']));

        $response = $this->getJson('/api/v1/health/ready');

        $response->assertStatus(503)
            ->assertJsonPath('data.status', 'fail')
            ->assertJsonPath('data.checks.database.status', 'fail');

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('db-internal', $body);
        $this->assertStringNotContainsString('hunter2', $body);
        $this->assertStringNotContainsString('SQLSTATE', $body);
    }

    public function test_health_responses_carry_security_headers(): void
    {
        $this->getJson('/api/v1/health')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}
