<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Events\Services\EventLifecycle;
use Illuminate\Console\Command;

final class PublishScheduledEventsCommand extends Command
{
    protected $signature = 'ticketos:events-publish-scheduled';

    protected $description = 'Publish scheduled events whose publication time has passed (audited)';

    public function handle(EventLifecycle $lifecycle): int
    {
        $published = $lifecycle->publishDue();
        $this->info("Published {$published} scheduled event(s).");

        return self::SUCCESS;
    }
}
