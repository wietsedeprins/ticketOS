<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('ticketos:scheduler-heartbeat')->everyMinute()->withoutOverlapping();
Schedule::command('queue:prune-failed', ['--hours' => 24 * 30])->daily();
