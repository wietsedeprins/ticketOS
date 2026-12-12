<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Tests\TestCase;

final class CorrelationIdTest extends TestCase
{
    public function test_valid_incoming_correlation_id_is_echoed(): void
    {
        $id = '3f1c9a62-1b7e-4b8e-9d55-0a4f3c6b2e11';

        $this->getJson('/api/v1/health', ['X-Correlation-ID' => $id])
            ->assertHeader('X-Correlation-ID', $id)
            ->assertJsonPath('meta.correlation_id', $id);
    }

    public function test_invalid_incoming_correlation_id_is_replaced(): void
    {
        $response = $this->getJson('/api/v1/health', ['X-Correlation-ID' => "evil\nlevel=emergency"]);

        $returned = (string) $response->headers->get('X-Correlation-ID');
        $this->assertNotSame("evil\nlevel=emergency", $returned);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $returned);
    }

    public function test_missing_correlation_id_is_generated(): void
    {
        $response = $this->getJson('/api/v1/health');

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $response->headers->get('X-Correlation-ID'));
    }

    public function test_error_responses_also_carry_the_correlation_id(): void
    {
        $id = 'test-correlation-0001';

        $this->getJson('/api/v1/does-not-exist', ['X-Correlation-ID' => $id])
            ->assertNotFound()
            ->assertHeader('X-Correlation-ID', $id)
            ->assertJsonPath('error.correlation_id', $id);
    }
}
