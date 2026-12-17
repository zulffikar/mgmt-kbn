<?php

namespace Tests\Feature;

use App\Models\ScheduleMonth;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InstallAppTest extends TestCase
{
    use RefreshDatabase;

    /** Other tests share a database seeded once per run; these tests need an empty one (rolled back after each test). */
    protected function setUp(): void
    {
        parent::setUp();

        Schema::disableForeignKeyConstraints();
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if ($table !== 'migrations') {
                DB::table($table)->delete();
            }
        }
        Schema::enableForeignKeyConstraints();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function install(array $options = []): PendingCommand
    {
        return $this->artisan('app:install', $options + [
            '--name' => 'Pak Ketua',
            '--email' => 'ketua@example.org',
            '--password' => 'a-long-password-1',
            '--no-interaction' => true,
        ]);
    }

    public function test_a_fresh_install_creates_the_baseline_and_only_the_first_admin(): void
    {
        $this->install()->assertSuccessful();

        $admin = User::sole();
        $this->assertSame('ketua@example.org', $admin->email);
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->hasRole('member'));
        $this->assertTrue(Hash::check('a-long-password-1', $admin->password));
        $this->assertTrue($admin->is_active);

        $this->assertSame(['Menyiram Tanaman', 'Memberi Makan dan Minum Ayam', 'Cuci Tempat Pakan dan Minum Ayam'], Task::orderBy('sort')->pluck('name')->all());
        $this->assertSame(['Memberi Makan dan Minum Ayam'], Task::where('is_required', true)->pluck('name')->all(), 'Only feeding is required');
        $this->assertSame(25, Setting::get('schedule.generate_day'));
        $this->assertSame('19:00', Setting::get('reminder.morning'));
        $this->assertSame(0, ScheduleMonth::count(), 'No demo schedule on a real install');
        $this->assertTrue(Role::findByName('member')->hasPermissionTo('Create:ShiftReport'));
        $this->assertFalse(Role::findByName('member')->hasPermissionTo('Create:EggDistribution'));
    }

    public function test_running_it_again_changes_nothing_and_adds_no_second_admin(): void
    {
        $this->install()->assertSuccessful();
        $admin = User::sole();
        $admin->update(['name' => 'Renamed']);
        Task::where('name', 'Menyiram Tanaman')->update(['is_active' => false]);
        Setting::put('schedule.generate_day', 20);

        $this->install(['--email' => 'other@example.org'])->assertSuccessful();

        $this->assertSame(1, User::count());
        $this->assertSame('Renamed', $admin->refresh()->name);
        $this->assertFalse(Task::where('name', 'Menyiram Tanaman')->first()->is_active);
        $this->assertSame(20, Setting::get('schedule.generate_day'));
        $this->assertSame(3, Task::count());
    }

    public function test_it_does_not_touch_existing_members_or_their_roles(): void
    {
        $this->install();
        $member = User::create(['name' => 'Awan', 'email' => 'awan@example.org', 'password' => 'secret-pass-1', 'is_active' => true]);
        $member->setAdmin(false);
        $hash = $member->password;

        $this->install()->assertSuccessful();

        $this->assertTrue($member->refresh()->hasRole('member'));
        $this->assertFalse($member->isAdmin());
        $this->assertSame($hash, $member->password);
    }

    public function test_weak_or_invalid_details_create_nothing(): void
    {
        $cases = [
            'short password' => ['--password' => 'short'],
            'bad email' => ['--email' => 'not-an-email'],
            'no name' => ['--name' => ''],
        ];

        foreach ($cases as $name => $options) {
            $this->install($options)->assertFailed();
            $this->assertSame(0, User::count(), $name);
        }
    }

    public function test_an_existing_email_is_refused_when_no_admin_exists_yet(): void
    {
        User::create(['name' => 'Taken', 'email' => 'ketua@example.org', 'password' => 'secret-pass-1', 'is_active' => true]);

        $this->install()->assertFailed();

        $this->assertFalse(User::sole()->isAdmin());
    }

    public function test_the_demo_seeder_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(\RuntimeException::class);
        try {
            (new DatabaseSeeder)->run();
        } finally {
            $this->assertSame(0, User::count());
        }
    }
}
