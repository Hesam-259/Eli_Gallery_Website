<?php

use Illuminate\Support\Facades\Schedule;

// Shared hosting: add a cron job that runs `php artisan schedule:run` every minute,
// or call `php artisan eli:expire` every 15 minutes directly.
Schedule::command('eli:expire')->everyTenMinutes()->withoutOverlapping();
