<?php

namespace App\Console\Commands;

use App\Enums\ScheduleStatus;
use App\Models\User;
use App\Services\BaselineData;
use App\Services\InitialData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

use function Laravel\Prompts\password;

/**
 * Puts the starting data on a fresh installation: baseline (roles, tasks, settings), the members,
 * and the first month's schedule. Safe to run again: it only adds what is missing.
 */
class LoadInitialData extends Command
{
    protected $signature = 'app:load-initial-data
        {--members= : Members CSV (default docs/data/members.csv)}
        {--schedule= : Schedule CSV (default docs/data/schedule-2026-11.csv)}
        {--no-schedule : Load only the members}
        {--draft : Load the schedule as a draft instead of publishing it}
        {--admin-password= : Password for new admins (prompted, hidden, when omitted)}';

    protected $description = 'Load the starting members and schedule on a fresh installation';

    public function handle(): int
    {
        try {
            return $this->load();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function load(): int
    {
        $rows = InitialData::readMembers($this->option('members') ?: base_path('docs/data/members.csv'));
        $adminPassword = $this->adminPassword($rows);

        BaselineData::install();
        $before = User::count();

        // Admins get the chosen password. Everyone else gets a random one nobody knows: they
        // set their own with "Forgot password", or an admin sets it under Members.
        $users = InitialData::members($rows, fn (array $row) => $row['role'] === 'admin' ? $adminPassword : Str::random(40));
        $this->info('Members: '.(User::count() - $before).' created, '.(count($users) - (User::count() - $before)).' already existed.');

        if ($this->option('no-schedule')) {
            return $this->finish($rows);
        }

        $schedule = InitialData::schedule(
            $this->option('schedule') ?: base_path('docs/data/schedule-2026-11.csv'),
            $users,
            $this->option('draft') ? ScheduleStatus::Draft : ScheduleStatus::Published,
        );

        $this->info($schedule
            ? $schedule->month->format('F Y')." schedule loaded ({$schedule->shifts()->count()} shifts, {$schedule->status->value}). No emails were sent."
            : 'That month already has a schedule; left as it is.');

        return $this->finish($rows);
    }

    /** Asks for a password only when an admin will actually be created. */
    private function adminPassword(array $rows): ?string
    {
        $needed = collect($rows)->contains(fn (array $row) => $row['role'] === 'admin' && ! User::where('email', $row['email'])->exists());

        if (! $needed) {
            return null;
        }

        $value = $this->option('admin-password') ?: ($this->input->isInteractive() ? password('Password for the new admins (at least 12 characters)', required: true) : null);
        $validator = Validator::make(['password' => $value], ['password' => ['required', Password::min(12)]]);

        if ($validator->fails()) {
            throw new RuntimeException($validator->errors()->first());
        }

        return $value;
    }

    private function finish(array $rows): int
    {
        if (collect($rows)->contains(fn (array $row) => str_ends_with($row['email'], '@kebunkomunal.com'))) {
            $this->warn('Some members have placeholder emails (@kebunkomunal.com). Replace them under Admin → Members, then ask each member to use "Forgot password".');
        }

        return self::SUCCESS;
    }
}
