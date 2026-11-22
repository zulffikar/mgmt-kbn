<?php

use App\Models\Setting;
use App\Models\SwapRequest;
use Illuminate\Support\Facades\Schedule;

// Daily backup of the database and files, then prune old backups.
// Needs mysqldump/mariadb-dump on the machine running the scheduler.
Schedule::command('backup:clean')->daily()->at('01:00');
Schedule::command('backup:run')->daily()->at('01:30');

// Next month's draft schedule, on the day set in settings (default the 25th).
Schedule::command('shifts:generate')
    ->dailyAt('06:00')
    ->when(fn () => today()->day === (int) Setting::get('schedule.generate_day', 25));

// Shift reminders (times from settings) and swap requests whose shift has started.
Schedule::command('shifts:remind')->everyFifteenMinutes();
Schedule::call(fn () => SwapRequest::expireStale())->name('swaps:expire')->everyFifteenMinutes();
