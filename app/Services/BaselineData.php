<?php

namespace App\Services;

use App\Enums\ShiftSession;
use App\Models\Setting;
use App\Models\Task;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * The data every installation needs, local or production: roles, what members may do,
 * the task list, and default settings. Safe to run again: it only adds what is missing
 * (except the member permissions, which are reset to the list below).
 */
class BaselineData
{
    /** Members view the schedule, eggs, and swaps, and fill in or correct any shift report. */
    public const MEMBER_PERMISSIONS = [
        'ViewAny:Shift', 'View:Shift',
        'ViewAny:ShiftReport', 'View:ShiftReport', 'Create:ShiftReport', 'Update:ShiftReport',
        'ViewAny:EggDistribution', 'View:EggDistribution',
        'ViewAny:SwapRequest', 'View:SwapRequest',
    ];

    /** Task name => required. Only feeding is required; watering (skipped when it rains) and washing are optional. */
    public const TASKS = [
        'Menyiram Tanaman' => false,
        'Memberi Makan dan Minum Ayam' => true,
        'Cuci Tempat Pakan dan Minum Ayam' => false,
    ];

    /** @return array{admin: Role, member: Role} */
    public static function install(): array
    {
        // Creates a permission row for every screen, so admins can adjust roles under Roles.
        Artisan::call('shield:generate', ['--all' => true, '--panel' => 'admin', '--option' => 'permissions']);

        $admin = Role::firstOrCreate(['name' => config('filament-shield.super_admin.name'), 'guard_name' => 'web']);
        $member = Role::firstOrCreate(['name' => config('filament-shield.panel_user.name'), 'guard_name' => 'web']);

        // The admin role needs no permissions of its own: Shield's super-admin gate allows everything.
        $member->syncPermissions(collect(self::MEMBER_PERMISSIONS)
            ->map(fn (string $name) => Permission::findOrCreate($name, 'web')));

        foreach (array_keys(self::TASKS) as $i => $name) {
            Task::firstOrCreate(['name' => $name], ['sort' => $i + 1, 'is_required' => self::TASKS[$name]]);
        }

        foreach (ShiftSession::cases() as $session) {
            [$start, $end] = $session->defaultTimes();
            Setting::firstOrCreate(['key' => "shift.{$session->value}"], ['value' => ['start' => $start, 'end' => $end]]);
            Setting::firstOrCreate(['key' => "reminder.{$session->value}"], ['value' => $session->defaultReminderTime()]);
        }
        Setting::firstOrCreate(['key' => 'schedule.generate_day'], ['value' => 25]);

        return ['admin' => $admin, 'member' => $member];
    }
}
