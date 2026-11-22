<?php

namespace Database\Seeders;

use App\Enums\ScheduleStatus;
use App\Enums\ShiftSession;
use App\Models\ScheduleMonth;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    /** Members in the order of the November 2026 schedule; Zul is the first admin. */
    private const MEMBERS = ['Awan', 'Achan', 'Rizal', 'Truong', 'Ferandy', 'Yusuf', 'Zul', 'Dito', 'Hernu', 'Gomet'];

    private const ADMINS = ['Zul'];

    private const MEMBER_PERMISSIONS = [
        'ViewAny:Shift', 'View:Shift',
        'ViewAny:ShiftReport', 'View:ShiftReport', 'Create:ShiftReport', 'Update:ShiftReport',
        'ViewAny:EggDistribution', 'View:EggDistribution',
        'ViewAny:SwapRequest', 'View:SwapRequest',
    ];

    public function run(): void
    {
        $admin = Role::firstOrCreate(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']);
        $member = Role::firstOrCreate(['name' => config('filament-shield.panel_user.name'), 'guard_name' => 'web']);

        // Admin has every permission through Shield's super-admin gate. Members can view
        // the schedule and fill in or correct any shift report (anyone may cover a shift).
        $member->syncPermissions(collect(self::MEMBER_PERMISSIONS)
            ->map(fn (string $name) => Permission::findOrCreate($name, 'web')));

        // Placeholder emails, to be replaced with real addresses in the app.
        $users = collect(self::MEMBERS)->mapWithKeys(function (string $name) use ($admin, $member) {
            $user = User::firstOrCreate(
                ['email' => strtolower($name).'@kebunkomunal.com'],
                ['name' => $name, 'password' => env('SEED_PASSWORD', 'password')],
            );
            $user->syncRoles(in_array($name, self::ADMINS) ? [$admin, $member] : [$member]);

            return [$name => $user];
        });

        foreach (['Menyiram Tanaman', 'Memberi Makan dan Minum Ayam'] as $i => $name) {
            Task::firstOrCreate(['name' => $name], ['sort' => $i + 1]);
        }

        foreach (ShiftSession::cases() as $session) {
            [$start, $end] = $session->defaultTimes();
            Setting::firstOrCreate(['key' => "shift.{$session->value}"], ['value' => ['start' => $start, 'end' => $end]]);
            Setting::firstOrCreate(['key' => "reminder.{$session->value}"], ['value' => $session->defaultReminderTime()]);
        }
        Setting::firstOrCreate(['key' => 'schedule.generate_day'], ['value' => 25]);

        $this->seedScheduleFromCsv(database_path('../docs/data/schedule-2026-11.csv'), $users->all());
    }

    /** CSV columns: date, pagi (morning member), sore (evening member). */
    private function seedScheduleFromCsv(string $path, array $users): void
    {
        $rows = array_map('str_getcsv', file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        array_shift($rows);

        $month = ScheduleMonth::firstOrCreate(
            ['month' => Carbon::parse($rows[0][0])->startOfMonth()],
            ['status' => ScheduleStatus::Published, 'published_at' => now()],
        );

        foreach ($rows as [$date, $morning, $evening]) {
            foreach ([ShiftSession::Morning->value => $morning, ShiftSession::Evening->value => $evening] as $session => $name) {
                [$start, $end] = ShiftSession::from($session)->defaultTimes();
                $month->shifts()->updateOrCreate(
                    ['date' => $date, 'session' => $session],
                    ['starts_at' => $start, 'ends_at' => $end, 'assigned_user_id' => $users[$name]->id],
                );
            }
        }
    }
}
