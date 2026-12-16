<?php

declare(strict_types=1);

namespace App\Domain\Payments\Sandbox;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProcessSandboxRefund implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly string $refundRef) {}

    public function handle(SandboxPsp $psp): void
    {
        $psp->completeRefund($this->refundRef);
    }
}
