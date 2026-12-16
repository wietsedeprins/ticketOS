<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('ticketos:scheduler-heartbeat')->everyMinute()->withoutOverlapping();
Schedule::command('queue:prune-failed', ['--hours' => 24 * 30])->daily();

// Support sessions also expire lazily on use; this closes and audits them on time.
Schedule::command('ticketos:support-expire')->everyMinute()->withoutOverlapping();

// Reservations also expire lazily when read; this releases stock on time.
Schedule::command('ticketos:reservations-expire')->everyMinute()->withoutOverlapping();
Schedule::command('ticketos:events-publish-scheduled')->everyMinute()->withoutOverlapping();

// Orders past their payment deadline (payments are synced first).
Schedule::command('ticketos:orders-expire')->everyMinute()->withoutOverlapping();
// Safety net for missed webhooks: ask the PSP about payments/refunds in progress.
Schedule::command('ticketos:payments-sync')->everyMinute()->withoutOverlapping();
Schedule::command('ticketos:domains-verify')->everyFiveMinutes()->withoutOverlapping();
// The sandbox PSP expires its own payments like a real provider would.
Schedule::command('ticketos:sandbox-psp', ['expire'])->everyMinute()->withoutOverlapping()
    ->when(static fn (): bool => (bool) config('ticketos.payments.sandbox_enabled'));
