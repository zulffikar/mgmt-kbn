<?php

namespace Tests\Feature;

use App\Enums\ShiftStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\EditProfile;
use App\Filament\Resources\EggDistributions\Pages\CreateEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\ListEggDistributions;
use App\Filament\Resources\Shifts\Pages\ListShifts;
use App\Filament\Widgets\AccountSetupBanner;
use App\Models\EggAdjustment;
use App\Models\EggDistribution;
use App\Models\ScheduleMonth;
use App\Models\Shift;
use App\Models\SwapRequest;
use App\Models\Task;
use App\Models\User;
use App\Notifications\EggsReceived;
use App\Notifications\EmailCheck;
use App\Notifications\SchedulePublished;
use App\Notifications\SwapRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class OnboardingAndAdminToolsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-22 17:00:00'); // 22 Nov: Truong morning, Gomet evening (in progress)
    }

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    private function shift(string $date, string $session): Shift
    {
        return Shift::whereDate('date', $date)->where('session', $session)->firstOrFail();
    }

    /** Submits the pop-up's form directly, without the automatic mount on page load. */
    private function openOnboardingForm()
    {
        session(['onboarding_shown' => true]);

        return Livewire::test(Dashboard::class);
    }

    private function details(array $override = []): array
    {
        return $override + ['email' => 'awan@real.example', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password', 'email_notifications' => true];
    }

    // ---- first-login pop-up ------------------------------------------------------------

    public function test_a_member_who_has_not_set_up_their_account_gets_the_pop_up_once_per_login(): void
    {
        $this->actingAs($this->user('Awan'));
        Livewire::test(Dashboard::class)->assertActionMounted('onboarding')->assertSee('Set up your account');
        $this->assertNull($this->user('Awan')->onboarded_at);

        // "Later": it does not come back during this login.
        Livewire::test(Dashboard::class)->assertActionNotMounted('onboarding');
    }

    public function test_it_does_not_appear_for_someone_who_already_set_up_their_account(): void
    {
        $awan = $this->user('Awan');
        $awan->update(['onboarded_at' => now(), 'email' => 'awan@real.example']);

        $this->actingAs($awan);
        Livewire::test(Dashboard::class)->assertActionNotMounted('onboarding')->assertDontSee('Set up your account');
        Livewire::test(AccountSetupBanner::class)->assertDontSee('Set up your account');
    }

    public function test_the_dashboard_banner_stays_after_later_until_the_account_is_set_up(): void
    {
        $awan = $this->user('Awan');
        $this->actingAs($awan);
        session(['onboarding_shown' => true]); // the pop-up was already shown and dismissed with \"Later\"

        // A remembered login never sees the pop-up again, so the banner carries the reminder.
        $this->assertTrue(AccountSetupBanner::canView());
        Livewire::test(AccountSetupBanner::class)->assertSee('You are not receiving emails yet');
        Livewire::test(Dashboard::class)->assertActionNotMounted('onboarding')->assertSeeLivewire(AccountSetupBanner::class);

        // The button on the banner opens the same set-up form.
        Livewire::test(Dashboard::class)->dispatch('open-account-setup')->assertActionMounted('onboarding');

        $this->openOnboardingForm()->callAction('onboarding', $this->details())->assertHasNoActionErrors();
        $this->assertFalse(AccountSetupBanner::canView());
    }

    public function test_the_banner_also_shows_for_a_set_up_member_who_still_has_a_placeholder_email(): void
    {
        $awan = $this->user('Awan');
        $awan->update(['onboarded_at' => now()]); // set up earlier, but the address is still @kebunkomunal.com
        $this->actingAs($awan);

        $this->assertTrue(AccountSetupBanner::canView());
        Livewire::test(AccountSetupBanner::class)->assertSee('You are not receiving emails yet');
    }

    public function test_saving_it_changes_email_and_password_records_the_choice_and_sends_a_check_email(): void
    {
        Notification::fake();
        $awan = $this->user('Awan');
        $this->actingAs($awan);

        $this->openOnboardingForm()
            ->callAction('onboarding', $this->details())
            ->assertHasNoActionErrors();

        $awan->refresh();
        $this->assertSame('awan@real.example', $awan->email);
        $this->assertTrue(Hash::check('a-new-password', $awan->password));
        $this->assertFalse(Hash::check('password', $awan->password));
        $this->assertTrue($awan->email_notifications);
        $this->assertTrue($awan->isOnboarded());
        Notification::assertSentTo($awan, EmailCheck::class);
    }

    public function test_choosing_no_emails_sends_no_check_email_and_turns_emails_off(): void
    {
        Notification::fake();
        $awan = $this->user('Awan');
        $this->actingAs($awan);

        $this->openOnboardingForm()
            ->callAction('onboarding', $this->details(['email_notifications' => false]))
            ->assertHasNoActionErrors();

        $this->assertFalse($awan->refresh()->email_notifications);
        $this->assertTrue($awan->isOnboarded());
        Notification::assertNothingSent();
    }

    public function test_it_refuses_placeholder_duplicate_or_unchanged_details_and_changes_nothing(): void
    {
        $awan = $this->user('Awan');
        $hash = $awan->password;
        $this->actingAs($awan);

        $cases = [
            'placeholder email' => [['email' => 'awan@kebunkomunal.com'], 'email'],
            'email of someone else' => [['email' => 'zul@kebunkomunal.com'], 'email'],
            'not an email' => [['email' => 'awan'], 'email'],
            'password unchanged' => [['password' => 'password', 'password_confirmation' => 'password'], 'password'],
            'password too short' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
            'confirmation differs' => [['password_confirmation' => 'something-else'], 'password'],
        ];

        foreach ($cases as $name => [$override, $field]) {
            $this->openOnboardingForm()
                ->callAction('onboarding', $this->details($override))
                ->assertHasActionErrors([$field]);
            $this->assertFalse($awan->refresh()->isOnboarded(), $name);
            $this->assertSame($hash, $awan->password, $name);
            $this->assertSame('awan@kebunkomunal.com', $awan->email, $name);
        }
    }

    // ---- email on/off ------------------------------------------------------------------

    public function test_a_member_with_emails_off_gets_only_the_in_app_notification(): void
    {
        Notification::fake();
        $off = $this->user('Hernu');
        $off->update(['email_notifications' => false, 'email' => 'hernu@real.example']);
        $on = $this->user('Ferandy');
        $on->update(['email' => 'ferandy@real.example']);

        $shift = $this->shift('2026-11-24', 'morning'); // Hernu's
        $swap = SwapRequest::ask($off, $shift, $on);
        SwapRequest::ask($on, $this->shift('2026-11-24', 'evening'), $off);

        Notification::assertSentTo($on, SwapRequested::class, fn ($n, array $channels) => $channels === ['mail', 'database']);
        Notification::assertSentTo($off, SwapRequested::class, fn ($n, array $channels) => $channels === ['database']);
        $this->assertSame(2, SwapRequest::count());
        $this->assertNotNull($swap);
    }

    public function test_publishing_a_schedule_respects_each_members_email_choice(): void
    {
        Notification::fake();
        $this->user('Awan')->update(['email_notifications' => false, 'email' => 'awan@real.example']);
        $this->user('Zul')->update(['email' => 'zul@real.example']);
        $month = ScheduleMonth::first();
        $month->update(['status' => 'draft', 'published_at' => null]);

        $month->publish();

        Notification::assertSentTo($this->user('Awan'), SchedulePublished::class, fn ($n, array $c) => $c === ['database']);
        Notification::assertSentTo($this->user('Zul'), SchedulePublished::class, fn ($n, array $c) => in_array('mail', $c));
    }

    public function test_a_placeholder_email_only_gets_the_bell_even_with_emails_on(): void
    {
        Notification::fake();
        $on = $this->user('Ferandy');
        $on->update(['email' => 'ferandy@real.example']);
        $placeholder = $this->user('Hernu'); // hernu@kebunkomunal.com, emails on by default
        $this->assertTrue($placeholder->email_notifications);

        SwapRequest::ask($on, $this->shift('2026-11-24', 'evening'), $placeholder);
        SwapRequest::ask($placeholder, $this->shift('2026-11-24', 'morning'), $on);

        Notification::assertSentTo($placeholder, SwapRequested::class, fn ($n, array $c) => $c === ['database']);
        Notification::assertSentTo($on, SwapRequested::class, fn ($n, array $c) => $c === ['mail', 'database']);
    }

    public function test_mail_to_a_placeholder_address_is_cancelled_so_it_never_bounces(): void
    {
        config(['kebun.mail_cc' => 'dev@example.com']);
        $sent = fn () => Mail::mailer('array')->getSymfonyTransport()->messages()->count();
        $before = $sent();

        Mail::raw('reset link', fn ($m) => $m->to('awan@KebunKomunal.com')); // password reset and other direct mail
        $this->assertSame($before, $sent());

        Mail::raw('real', fn ($m) => $m->to('awan@real.example'));
        $this->assertSame($before + 1, $sent());
    }

    public function test_the_profile_page_has_the_email_switch(): void
    {
        $awan = $this->user('Awan');
        $this->actingAs($awan);

        Livewire::test(EditProfile::class)
            ->assertSet('data.email_notifications', true)
            ->fillForm(['email_notifications' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($awan->refresh()->email_notifications);
    }

    public function test_recording_eggs_for_a_family_notifies_that_family(): void
    {
        Notification::fake();
        $zul = $this->user('Zul');
        $this->shift('2026-11-02', 'morning')->report()->create(['performed_by_id' => $zul->id, 'reported_by_id' => $zul->id, 'eggs_collected' => 10]);
        $this->actingAs($zul);

        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $this->user('Dito')->id, 'quantity' => 4])
            ->call('create')
            ->assertHasNoFormErrors();

        Notification::assertSentTo($this->user('Dito'), EggsReceived::class);
        Notification::assertSentToTimes($this->user('Dito'), EggsReceived::class, 1);
        Notification::assertNotSentTo($zul, EggsReceived::class);
    }

    // ---- mark as done ------------------------------------------------------------------

    public function test_an_admin_marks_a_started_shift_as_done_and_it_gets_a_report_with_every_task(): void
    {
        $zul = $this->user('Zul');
        $shift = $this->shift('2026-11-22', 'morning'); // Truong's, started 05:00, no report
        $this->actingAs($zul);

        Livewire::test(ListShifts::class, ['tableFilters' => ['upcoming' => ['isActive' => false]]])
            ->callTableAction('markDone', $shift, ['performed_by_id' => $zul->id, 'eggs_collected' => 6, 'notes' => 'Handled by admin'])
            ->assertHasNoTableActionErrors();

        $report = $shift->refresh()->report;
        $this->assertSame($zul->id, $report->performed_by_id);
        $this->assertSame($zul->id, $report->reported_by_id);
        $this->assertSame(6, $report->eggs_collected);
        $this->assertEqualsCanonicalizing(Task::active()->pluck('id')->all(), $report->tasks->pluck('id')->all());
        $this->assertSame(ShiftStatus::Covered, $shift->status());
        $this->assertSame(6, EggDistribution::stock());
    }

    public function test_mark_as_done_is_only_for_admins_and_only_for_started_shifts_without_a_report(): void
    {
        $this->actingAs($this->user('Awan'));
        Livewire::test(ListShifts::class, ['tableFilters' => ['upcoming' => ['isActive' => false]]])
            ->set('activeTab', 'everyone')
            ->assertTableActionHidden('markDone', $this->shift('2026-11-22', 'morning'));

        $this->actingAs($this->user('Zul'));
        $list = Livewire::test(ListShifts::class, ['tableFilters' => ['upcoming' => ['isActive' => false]]]);
        $list->assertTableActionVisible('markDone', $this->shift('2026-11-22', 'morning'))
            ->assertTableActionHidden('markDone', $this->shift('2026-11-23', 'morning')); // has not started

        $done = $this->shift('2026-11-22', 'evening');
        $done->report()->create(['performed_by_id' => $done->assigned_user_id, 'reported_by_id' => $done->assigned_user_id, 'eggs_collected' => 1]);
        Livewire::test(ListShifts::class, ['tableFilters' => ['upcoming' => ['isActive' => false]]])
            ->assertTableActionHidden('markDone', $done);
    }

    // ---- egg stock adjustments ----------------------------------------------------------

    private function stockOf(int $eggs): void
    {
        $zul = $this->user('Zul');
        $this->shift('2026-11-02', 'morning')->report()->create(['performed_by_id' => $zul->id, 'reported_by_id' => $zul->id, 'eggs_collected' => $eggs]);
    }

    public function test_an_admin_removes_and_adds_eggs_and_the_stock_follows(): void
    {
        $this->stockOf(20);
        $this->actingAs($this->user('Zul'));

        Livewire::test(ListEggDistributions::class)
            ->callAction('adjustStock', ['direction' => 'remove', 'quantity' => 3, 'reason' => '3 broke', 'adjusted_on' => '2026-11-22'])
            ->assertHasNoActionErrors();
        $this->assertSame(17, EggDistribution::stock());
        $this->assertSame(-3, EggAdjustment::sole()->quantity);

        Livewire::test(ListEggDistributions::class)
            ->callAction('adjustStock', ['direction' => 'add', 'quantity' => 5, 'reason' => 'Found in the corner', 'adjusted_on' => '2026-11-22']);
        $this->assertSame(22, EggDistribution::stock());
        $this->assertSame([-3, 5], EggAdjustment::orderBy('id')->pluck('quantity')->all());
    }

    public function test_removing_more_than_the_stock_is_refused_and_distributions_use_the_adjusted_stock(): void
    {
        $this->stockOf(10);
        $zul = $this->user('Zul');
        $this->actingAs($zul);

        Livewire::test(ListEggDistributions::class)
            ->callAction('adjustStock', ['direction' => 'remove', 'quantity' => 11, 'reason' => 'too many', 'adjusted_on' => '2026-11-22']);
        $this->assertSame(0, EggAdjustment::count());
        $this->assertSame(10, EggDistribution::stock());

        EggAdjustment::record($zul, -4, 'broken');
        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $this->user('Awan')->id, 'quantity' => 7])
            ->call('create')
            ->assertHasFormErrors(['quantity']); // 10 - 4 = 6 in stock
        Livewire::test(CreateEggDistribution::class)
            ->fillForm(['distributed_on' => '2026-11-22', 'user_id' => $this->user('Awan')->id, 'quantity' => 6])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame(0, EggDistribution::stock());
    }

    public function test_the_adjustment_needs_a_reason_and_at_least_one_egg_and_members_cannot_use_it(): void
    {
        $this->actingAs($this->user('Zul'));
        Livewire::test(ListEggDistributions::class)
            ->callAction('adjustStock', ['direction' => 'add', 'quantity' => 0, 'reason' => '', 'adjusted_on' => '2026-11-22'])
            ->assertHasActionErrors(['quantity', 'reason']);

        $this->actingAs($this->user('Awan'));
        Livewire::test(ListEggDistributions::class)->assertActionHidden('adjustStock');
        $this->assertSame(0, EggAdjustment::count());
    }

    // ---- phone layout --------------------------------------------------------------------

    public function test_the_phone_layout_can_be_forced_or_turned_off(): void
    {
        config(['kebun.force_mobile' => true]);
        $this->get('/admin/login')->assertSee('One phone-sized column', false);

        config(['kebun.force_mobile' => false]);
        $this->get('/admin/login')->assertDontSee('One phone-sized column', false);
    }
}
