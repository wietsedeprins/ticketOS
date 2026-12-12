<?php

declare(strict_types=1);

namespace App\Infrastructure\Health\Checks;

use App\Infrastructure\Health\HealthCheck;
use Illuminate\Filesystem\FilesystemManager;

/**
 * Verifies the object storage disk answers. Uses a read-only existence
 * check (a HEAD request on S3) so the probe never writes data.
 */
final class StorageCheck implements HealthCheck
{
    public function __construct(
        private readonly FilesystemManager $filesystems,
        private readonly string $disk,
    ) {}

    public function name(): string
    {
        return 'storage';
    }

    public function check(): void
    {
        // Call Flysystem directly: it throws on connection/auth/bucket errors,
        // whereas Laravel's adapter may swallow them depending on 'throw'.
        // A missing object is a healthy answer.
        $this->filesystems->disk($this->disk)->getDriver()->fileExists('.health/probe');
    }
}
