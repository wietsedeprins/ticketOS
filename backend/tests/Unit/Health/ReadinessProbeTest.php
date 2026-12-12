<?php

declare(strict_types=1);

namespace Tests\Unit\Health;

use App\Infrastructure\Health\HealthCheck;
use App\Infrastructure\Health\ReadinessProbe;
use RuntimeException;
use Tests\TestCase;

final class ReadinessProbeTest extends TestCase
{
    public function test_all_healthy_is_ready(): void
    {
        $report = (new ReadinessProbe([$this->check('database'), $this->check('redis')], ['database', 'redis']))->run();

        $this->assertTrue($report->isReady());
        $this->assertSame('ok', $report->status());
    }

    public function test_failing_critical_check_is_not_ready(): void
    {
        $report = (new ReadinessProbe([$this->check('database', fails: true), $this->check('redis')], ['database']))->run();

        $this->assertFalse($report->isReady());
        $this->assertSame('fail', $report->status());
        $this->assertSame('fail', $report->checksToArray()['database']['status']);
        $this->assertTrue($report->checksToArray()['database']['critical']);
    }

    public function test_failing_non_critical_check_is_degraded_but_ready(): void
    {
        $report = (new ReadinessProbe([$this->check('database'), $this->check('storage', fails: true)], ['database']))->run();

        $this->assertTrue($report->isReady());
        $this->assertSame('degraded', $report->status());
        $this->assertFalse($report->checksToArray()['storage']['critical']);
    }

    private function check(string $name, bool $fails = false): HealthCheck
    {
        return new class($name, $fails) implements HealthCheck
        {
            public function __construct(private readonly string $name, private readonly bool $fails) {}

            public function name(): string
            {
                return $this->name;
            }

            public function check(): void
            {
                if ($this->fails) {
                    throw new RuntimeException('connection refused to db-internal-host:3306 user=secret');
                }
            }
        };
    }
}
