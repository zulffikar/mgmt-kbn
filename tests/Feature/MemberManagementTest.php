<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Filament\Resources\Users\UserResource;
use App\Models\Shift;
use App\Models\SwapRequest;
use App\Models\User;
use App\Services\ScheduleGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class MemberManagementTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-22 17:00:00');
    }

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    public function test_an_admin_adds_a_member_who_can_log_in_and_is_in_the_next_schedule(): void
    {
        $this->actingAs($this->user('Zul'));

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Budi', 'email' => 'budi@kebunkomunal.com', 'password' => 'password', 'is_admin' => false, 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $budi = $this->user('Budi');
        $this->assertTrue($budi->hasRole('member'));
        $this->assertFalse($budi->isAdmin());
        $this->assertTrue(auth()->guard()->validate(['email' => 'budi@kebunkomunal.com', 'password' => 'password']));

        $shifts = app(ScheduleGenerator::class)->generate(Carbon::parse('2026-12-01'))->shifts()->get();
        $this->assertGreaterThanOrEqual(5, $shifts->where('assigned_user_id', $budi->id)->count());
    }

    public function test_admin_access_can_be_granted_and_taken_away_and_members_keep_the_member_role(): void
    {
        $this->actingAs($this->user('Zul'));
        $awan = $this->user('Awan');

        Livewire::test(EditUser::class, ['record' => $awan->getRouteKey()])
            ->assertSet('data.is_admin', false)
            ->fillForm(['is_admin' => true])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($awan->refresh()->isAdmin());
        $this->assertTrue($awan->hasRole('member'));

        Livewire::test(EditUser::class, ['record' => $awan->getRouteKey()])
            ->assertSet('data.is_admin', true)
            ->fillForm(['is_admin' => false])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($awan->refresh()->isAdmin());
        $this->assertTrue($awan->hasRole('member'));
    }

    public function test_an_admin_cannot_remove_their_own_access_or_deactivate_themselves(): void
    {
        $zul = $this->user('Zul');
        $this->user('Awan')->setAdmin(true); // a second admin exists, so only the "self" rule applies
        $this->actingAs($zul);

        Livewire::test(EditUser::class, ['record' => $zul->getRouteKey()])
            ->fillForm(['is_admin' => false])->call('save')->assertHasFormErrors(['is_admin']);
        Livewire::test(EditUser::class, ['record' => $zul->getRouteKey()])
            ->fillForm(['is_active' => false])->call('save')->assertHasFormErrors(['is_active']);

        $this->assertTrue($zul->refresh()->isAdmin());
        $this->assertTrue($zul->is_active);
    }

    public function test_changing_the_email_keeps_the_password_unless_a_new_one_is_given(): void
    {
        $this->actingAs($this->user('Zul'));
        $awan = $this->user('Awan');
        $hash = $awan->password;

        Livewire::test(EditUser::class, ['record' => $awan->getRouteKey()])
            ->fillForm(['email' => 'awan.real@gmail.com', 'password' => ''])->call('save')->assertHasNoFormErrors();
        $this->assertSame('awan.real@gmail.com', $awan->refresh()->email);
        $this->assertSame($hash, $awan->password);

        Livewire::test(EditUser::class, ['record' => $awan->getRouteKey()])
            ->fillForm(['password' => 'newpassword'])->call('save')->assertHasNoFormErrors();
        $this->assertNotSame($hash, $awan->refresh()->password);
    }

    public function test_a_deactivated_member_cannot_open_the_panel_and_is_left_out_of_new_schedules(): void
    {
        $this->actingAs($this->user('Zul'));
        $gomet = $this->user('Gomet');
        Livewire::test(EditUser::class, ['record' => $gomet->getRouteKey()])
            ->fillForm(['is_active' => false])->call('save')->assertHasNoFormErrors();

        $this->actingAs($gomet->refresh())->get('/admin')->assertForbidden();

        $this->actingAs($this->user('Zul'));
        $shifts = app(ScheduleGenerator::class)->generate(Carbon::parse('2026-12-01'))->shifts()->get();
        $this->assertSame(0, $shifts->where('assigned_user_id', $gomet->id)->count());
        $this->assertSame(62, $shifts->count());
        $this->assertLessThanOrEqual(1, $shifts->countBy('assigned_user_id')->max() - $shifts->countBy('assigned_user_id')->min());
    }

    public function test_the_member_list_is_for_admins_only_and_defaults_to_active_members(): void
    {
        $this->user('Gomet')->update(['is_active' => false]);

        $this->actingAs($this->user('Awan'));
        $this->get(UserResource::getUrl('index'))->assertForbidden();
        $this->get(UserResource::getUrl('create'))->assertForbidden();

        $this->actingAs($this->user('Zul'));
        Livewire::test(ListUsers::class)
            ->assertCountTableRecords(10)
            ->assertCanNotSeeTableRecords([$this->user('Gomet')])
            ->set('activeTab', 'inactive')
            ->assertCanSeeTableRecords([$this->user('Gomet')])
            ->assertCountTableRecords(1);
    }

    public function test_the_member_list_shows_only_the_badges_that_matter(): void
    {
        $this->user('Awan')->update(['shift_preference' => 'evening']);
        $this->user('Rizal')->update(['away_until' => today()->addDays(3)]);

        $this->assertSame(['Evening only', 'No real email'], UsersTable::badges($this->user('Awan')));
        $this->assertSame(['Admin', 'No shifts', 'No real email'], UsersTable::badges($this->user('Muflih')));
        $this->assertSame('Away until', substr(UsersTable::badges($this->user('Rizal'))[0], 0, 10));
        $this->user('Dito')->update(['email' => 'dito.real@gmail.com']);
        $this->assertSame([], UsersTable::badges($this->user('Dito')), 'An ordinary member with a real email has no badge');
    }

    public function test_a_member_off_the_duty_schedule_gets_no_generated_shifts_and_cannot_be_asked_to_swap(): void
    {
        $zul = $this->user('Zul');
        $muflih = $this->user('Muflih');
        $this->assertTrue($muflih->isAdmin());
        $this->assertFalse($muflih->on_schedule);

        $december = app(ScheduleGenerator::class)->generate(Carbon::parse('2026-12-01'))->shifts()->get();
        $this->assertSame(0, $december->where('assigned_user_id', $muflih->id)->count());
        $this->assertSame(62, $december->count());
        $this->assertSame(10, $december->pluck('assigned_user_id')->unique()->count());

        $this->expectException(\RuntimeException::class);
        SwapRequest::ask($zul, Shift::where('assigned_user_id', $zul->id)->whereDate('date', '>=', today())->first(), $muflih);
    }

    public function test_the_duty_schedule_switch_can_be_changed_in_the_member_form(): void
    {
        $this->actingAs($this->user('Zul'));
        $awan = $this->user('Awan');

        Livewire::test(EditUser::class, ['record' => $awan->getRouteKey()])
            ->assertSet('data.on_schedule', true)
            ->fillForm(['on_schedule' => false])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($awan->refresh()->on_schedule);

        $this->assertSame(0, User::onSchedule()->where('name', 'Awan')->count());
        $this->assertSame(9, User::onSchedule()->count());
    }
}
