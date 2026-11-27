<?php

namespace App\Services;

use App\Enums\ScheduleStatus;
use App\Enums\ShiftSession;
use App\Models\ScheduleMonth;
use App\Models\User;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Loads the starting members and the first month's schedule from CSV files, for the demo
 * seeder (local) and `app:load-initial-data` (live). Existing members and months are never changed.
 */
class InitialData
{
    /**
     * Columns: name, email, role (admin or member), on_schedule (1 or 0).
     *
     * @return array<int, array{name: string, email: string, role: string, on_schedule: bool}>
     */
    public static function readMembers(string $path): array
    {
        $rows = self::readCsv($path);
        $members = [];

        foreach ($rows as $i => $row) {
            $row += ['name' => '', 'email' => '', 'role' => '', 'on_schedule' => '1'];
            $validator = Validator::make($row, [
                'name' => ['required', 'string', 'max:80'],
                'email' => ['required', 'email', 'max:255'],
                'role' => ['required', 'in:admin,member'],
                'on_schedule' => ['required', 'in:0,1'],
            ]);

            if ($validator->fails()) {
                throw new RuntimeException('Members file, line '.($i + 2).': '.$validator->errors()->first());
            }

            $members[] = ['name' => $row['name'], 'email' => strtolower($row['email']), 'role' => $row['role'], 'on_schedule' => $row['on_schedule'] === '1'];
        }

        if (collect($members)->pluck('email')->duplicates()->isNotEmpty() || collect($members)->pluck('name')->duplicates()->isNotEmpty()) {
            throw new RuntimeException('Members file: names and emails must be unique.');
        }

        return $members;
    }

    /**
     * Creates the members that do not exist yet (matched by email) and returns every listed
     * member by name. Existing members keep their password, roles, and settings.
     *
     * @param  array<int, array{name: string, email: string, role: string, on_schedule: bool}>  $rows
     * @param  Closure(array): string  $passwordFor  plain password for a member that is created
     * @return array<string, User>
     */
    public static function members(array $rows, Closure $passwordFor): array
    {
        $users = [];

        foreach ($rows as $row) {
            $user = User::firstOrCreate(
                ['email' => $row['email']],
                ['name' => $row['name'], 'password' => $passwordFor($row), 'is_active' => true, 'on_schedule' => $row['on_schedule']],
            );

            if ($user->wasRecentlyCreated) {
                $user->setAdmin($row['role'] === 'admin');
            }

            $users[$row['name']] = $user;
        }

        return $users;
    }

    /**
     * Loads a month from a CSV with the columns date, pagi (morning member), sore (evening
     * member). Does nothing and returns null when that month already exists. No emails are sent.
     *
     * @param  array<string, User>  $users  by name
     */
    public static function schedule(string $path, array $users, ScheduleStatus $status = ScheduleStatus::Published): ?ScheduleMonth
    {
        $rows = self::readCsv($path);
        $month = Carbon::parse($rows[0]['date'])->startOfMonth();

        foreach ($rows as $i => $row) {
            foreach (['pagi', 'sore'] as $column) {
                if (! isset($users[$row[$column] ?? ''])) {
                    throw new RuntimeException('Schedule file, line '.($i + 2).': unknown member "'.($row[$column] ?? '').'".');
                }
            }
        }

        if (ScheduleMonth::whereDate('month', $month)->exists()) {
            return null;
        }

        $schedule = ScheduleMonth::create([
            'month' => $month,
            'status' => $status,
            'published_at' => $status === ScheduleStatus::Published ? now() : null,
        ]);

        foreach ($rows as $row) {
            foreach ([ShiftSession::Morning->value => $row['pagi'], ShiftSession::Evening->value => $row['sore']] as $session => $name) {
                [$start, $end] = ShiftSession::from($session)->defaultTimes();
                $schedule->shifts()->create([
                    'date' => $row['date'],
                    'session' => $session,
                    'starts_at' => $start,
                    'ends_at' => $end,
                    'assigned_user_id' => $users[$name]->id,
                ]);
            }
        }

        return $schedule;
    }

    /** @return array<int, array<string, string>> rows keyed by the header line */
    private static function readCsv(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("File not found: {$path}");
        }

        $lines = array_map('str_getcsv', file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        $header = array_map(fn ($h) => strtolower(trim(ltrim((string) $h, "\u{FEFF}"))), array_shift($lines) ?? []);

        if ($lines === []) {
            throw new RuntimeException("No rows in {$path}");
        }

        return array_map(fn (array $line) => array_combine($header, array_pad(array_map('trim', $line), count($header), '')), $lines);
    }
}
