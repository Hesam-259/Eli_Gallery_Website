<?php

use Illuminate\Support\Facades\Schedule;

// Shared hosting: add a cron job that runs `php artisan schedule:run` every minute,
// or call `php artisan eli:expire` every 15 minutes directly.
Schedule::command('eli:expire')->everyTenMinutes()->withoutOverlapping();
// Shared hosting: run `php artisan schedule:run` every minute from cron.
// The queue worker is guarded by a file lock (flock) inside eli:queue-work.
Schedule::command('eli:queue-work')->everyMinute()->withoutOverlapping();
// Recover campaigns left in queued/processing after a worker crash or timeout.
Schedule::command('eli:campaign-recover')->everyMinute()->withoutOverlapping();
