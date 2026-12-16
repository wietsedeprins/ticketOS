<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('ticketos:scheduler-heartbeat')->everyMinute()->withoutOverlapping();
Schedule::command('queue:prune-failed', ['--hours' => 24 * 30])->daily();

// Support sessions also expire lazily on use; this closes and audits them on time.
Schedule::command('ticketos:support-expire')->everyMinute()->withoutOverlapping();

// Reservations also expire lazily when read; this releases stock on time.
Schedule::command('ticketos:reservations-expire')->everyMinute()->withoutOverlapping();
Schedule::command('ticketos:events-publish-scheduled')->everyMinute()->withoutOverlapping();
