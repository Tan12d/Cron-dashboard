<?php

use Illuminate\Support\Facades\Schedule;

// Run with `php artisan schedule:work` (foreground) or `schedule:run` every minute from Task Scheduler / cron.
Schedule::command('schedules:dispatch')->everyMinute()->withoutOverlapping();
Schedule::command('runs:expire')->everyMinute()->withoutOverlapping();
Schedule::command('agents:check')->everyMinute()->withoutOverlapping();
Schedule::command('model:prune')->daily(); // removes runs older than RUN_RETENTION_DAYS
