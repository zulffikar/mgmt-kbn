<?php

namespace Database\Seeders;

use App\Enums\ScheduleStatus;
use App\Enums\ShiftSession;
use App\Models\ScheduleMonth;
use App\Models\User;
use App\Services\BaselineData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DatabaseSeeder extends Seeder
{
    /** Members in the order of the November 2026 schedule; Zul is the first admin. */
    private const MEMBERS = ['Awan', 'Achan', 'Rizal', 'Truong', 'Ferandy', 'Yusuf', 'Zul', 'Dito', 'Hernu', 'Gomet'];

    private const ADMINS = ['Zul'];

    /** An admin who manages the app but never gets daily shifts. */
    private const MANAGER = 'Muflih';

    public function run(): void
    {
        // Local development only: it creates members with a known password.
        if (app()->isProduction()) {
            throw new \RuntimeException('The demo seeder must not run in production. Use `php artisan app:install`.');
        }

        ['admin' => $admin, 'member' => $member] = BaselineData::install();

        // Placeholder emails, to be replaced with real addresses in the app.
        $users = collect(self::MEMBERS)->mapWithKeys(function (string $name) use ($admin, $member) {
            $user = User::firstOrCreate(
                ['email' => strtolower($name).'@kebunkomunal.com'],
                ['name' => $name, 'password' => env('SEED_PASSWORD', 'password')],
            );
            $user->syncRoles(in_array($name, self::ADMINS) ? [$admin, $member] : [$member]);

            return [$name => $user];
        });

        $manager = User::firstOrCreate(
            ['email' => strtolower(self::MANAGER).'@kebunkomunal.com'],
            ['name' => self::MANAGER, 'password' => env('SEED_PASSWORD', 'password'), 'on_schedule' => false],
        );
        $manager->syncRoles([$admin, $member]);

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
