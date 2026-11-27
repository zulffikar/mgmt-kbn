<?php

namespace Database\Seeders;

use App\Services\BaselineData;
use App\Services\InitialData;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Local development only: it creates members with a known password.
        if (app()->isProduction()) {
            throw new \RuntimeException('The demo seeder must not run in production. Use `php artisan app:install` or `php artisan app:load-initial-data`.');
        }

        BaselineData::install();

        // Everyone gets the same known password. Placeholder emails, replaced in the app later.
        $users = InitialData::members(
            InitialData::readMembers(base_path('docs/data/members.csv')),
            fn () => env('SEED_PASSWORD', 'password'),
        );

        InitialData::schedule(base_path('docs/data/schedule-2026-11.csv'), $users);
    }
}
