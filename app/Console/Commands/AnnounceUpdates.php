<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\UpdatesAnnounced;
use App\Services\Changelog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the admins (bell, once) about changelog entries that were not announced yet. Run by the
 * deploy script after the migrations, and daily as a back-up. Running it again announces nothing twice.
 */
class AnnounceUpdates extends Command
{
    protected $signature = 'updates:announce';

    protected $description = 'Send each admin one bell notification for the app updates not announced yet';

    public function handle(): int
    {
        $last = Setting::get('changelog.announced_until');
        $new = Changelog::entries()->filter(fn (array $entry) => ! $last || $entry['at']->gt(Carbon::parse($last)))->values();

        if ($new->isEmpty()) {
            $this->info('No new updates to announce.');

            return self::SUCCESS;
        }

        $admins = User::role(config('filament-shield.super_admin.name'))->where('is_active', true)->get();
        Notification::send($admins, new UpdatesAnnounced($new));
        Setting::put('changelog.announced_until', $new->first()['at']->toIso8601String());

        $this->info("Announced {$new->count()} update(s) to {$admins->count()} admin(s).");

        return self::SUCCESS;
    }
}
