<?php

namespace Tests\Feature;

use App\Enums\ScheduleStatus;
use App\Models\ScheduleMonth;
use App\Models\Shift;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LoadInitialDataTest extends TestCase
{
    use RefreshDatabase;

    /** These tests need an empty database (the shared one is seeded once per run; changes roll back per test). */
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

    private function load(array $options = [])
    {
        return $this->artisan('app:load-initial-data', $options + ['--admin-password' => 'a-long-password-1', '--no-interaction' => true]);
    }

    private function tempFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kbn');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return $path;
    }

    public function test_it_loads_the_members_roles_and_the_original_november_schedule_without_sending_anything(): void
    {
        Notification::fake();

        $this->load()->assertSuccessful();

        $this->assertSame(11, User::count());
        $this->assertSame(['Muflih', 'Zul'], User::role('admin')->orderBy('name')->pluck('name')->all());
        $this->assertFalse(User::where('name', 'Muflih')->value('on_schedule') === true);
        $this->assertTrue(User::where('name', 'Awan')->first()->hasRole('member'));
        $this->assertCount(2, Task::all());

        $month = ScheduleMonth::sole();
        $this->assertSame(ScheduleStatus::Published, $month->status);
        $this->assertSame(60, Shift::count());
        $this->assertSame('Truong', Shift::whereDate('date', '2026-11-22')->where('session', 'morning')->first()->assignedUser->name);
        $this->assertSame('Gomet', Shift::whereDate('date', '2026-11-22')->where('session', 'evening')->first()->assignedUser->name);
        Notification::assertNothingSent();
    }

    public function test_admins_get_the_chosen_password_and_everyone_else_a_password_nobody_knows(): void
    {
        $this->load()->assertSuccessful();

        $this->assertTrue(Hash::check('a-long-password-1', User::where('name', 'Zul')->value('password')));
        $this->assertTrue(Hash::check('a-long-password-1', User::where('name', 'Muflih')->value('password')));
        foreach (User::role('member')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'admin'))->get() as $member) {
            $this->assertFalse(Hash::check('password', $member->password));
            $this->assertFalse(Hash::check('a-long-password-1', $member->password));
        }
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $this->load()->assertSuccessful();
        $awan = User::where('name', 'Awan')->first();
        $awan->update(['on_schedule' => false]);
        $awan->setAdmin(true);
        Shift::first()->update(['assigned_user_id' => $awan->id]);
        $hash = $awan->password;

        $this->load()->assertSuccessful();

        $this->assertSame(11, User::count());
        $this->assertSame(1, ScheduleMonth::count());
        $this->assertSame(60, Shift::count());
        $awan->refresh();
        $this->assertSame($hash, $awan->password);
        $this->assertTrue($awan->isAdmin());
        $this->assertFalse($awan->on_schedule);
        $this->assertSame($awan->id, Shift::orderBy('id')->first()->assigned_user_id);
    }

    public function test_it_can_load_a_real_member_list_from_another_file_and_the_schedule_as_a_draft(): void
    {
        $members = $this->tempFile("name,email,role,on_schedule\nAwan,awan@real.example,admin,1\nAchan,achan@real.example,member,1\n");
        $schedule = $this->tempFile("date,pagi,sore\n2026-12-01,Awan,Achan\n2026-12-02,Achan,Awan\n");

        $this->load(['--members' => $members, '--schedule' => $schedule, '--draft' => true])->assertSuccessful();

        $this->assertSame(['awan@real.example', 'achan@real.example'], User::orderBy('id')->pluck('email')->all());
        $month = ScheduleMonth::sole();
        $this->assertSame(ScheduleStatus::Draft, $month->status);
        $this->assertNull($month->published_at);
        $this->assertSame(4, Shift::count());
    }

    public function test_bad_input_changes_nothing(): void
    {
        $cases = [
            'short admin password' => [[], ['--admin-password' => 'short']],
            'bad role' => [['--members' => $this->tempFile("name,email,role,on_schedule\nAwan,a@b.org,boss,1\n")], []],
            'bad email' => [['--members' => $this->tempFile("name,email,role,on_schedule\nAwan,nope,member,1\n")], []],
            'duplicate email' => [['--members' => $this->tempFile("name,email,role,on_schedule\nA,a@b.org,member,1\nB,a@b.org,member,1\n")], []],
            'missing file' => [['--members' => '/nonexistent/members.csv'], []],
            'schedule names a stranger' => [['--members' => $this->tempFile("name,email,role,on_schedule\nAwan,a@b.org,member,1\n"), '--schedule' => $this->tempFile("date,pagi,sore\n2026-12-01,Awan,Stranger\n")], []],
        ];

        foreach ($cases as $name => [$options, $extra]) {
            $this->load($options + $extra)->assertFailed();
            $this->assertSame(0, ScheduleMonth::count(), $name);
            if ($name !== 'schedule names a stranger') {
                $this->assertSame(0, User::count(), $name);
            }
        }
    }

    public function test_the_password_is_not_needed_when_every_admin_already_exists(): void
    {
        $this->load()->assertSuccessful();

        $this->artisan('app:load-initial-data', ['--no-interaction' => true])->assertSuccessful();
    }

    public function test_it_warns_about_placeholder_emails(): void
    {
        $this->load()->expectsOutputToContain('placeholder emails')->assertSuccessful();

        $this->load(['--members' => $this->tempFile("name,email,role,on_schedule\nAwan,awan@real.example,admin,1\n"), '--no-schedule' => true])
            ->doesntExpectOutputToContain('placeholder emails')->assertSuccessful();
    }
}
