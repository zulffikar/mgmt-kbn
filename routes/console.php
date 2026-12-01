<?php

use App\Models\FeedPurchase;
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
// Back-up for deploy.sh: tell the admins about app updates that were not announced yet.
Schedule::command('updates:announce')->dailyAt('07:30');
// Tell the admins when the feed in use is about to run out.
Schedule::call(fn () => FeedPurchase::notifyIfLow())->name('feed:check')->dailyAt('07:00');
Schedule::call(fn () => SwapRequest::expireStale())->name('swaps:expire')->everyFifteenMinutes();
