<?php

namespace Tests\Feature;

use App\Enums\ScheduleStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Login;
use App\Filament\Pages\QrCode;
use App\Http\Controllers\QrCodeController;
use App\Models\ScheduleMonth;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QrAndDutyPopupTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // 22 Nov 2026: Truong has the Morning shift (05:00-08:00), Gomet the Evening one (16:00-18:00).
        $this->travelTo('2026-11-22 16:30:00');
        User::query()->update(['onboarded_at' => now()]); // the first-login pop-up is tested elsewhere
    }

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    public function test_scanning_the_code_sends_guests_to_login_and_members_to_the_dashboard(): void
    {
        $this->get('/kandang')->assertRedirect('/admin');

        $this->get('/admin')->assertRedirect(route('filament.admin.auth.login'));

        $this->actingAs($this->user('Awan'))->get('/admin')->assertOk();
    }

    public function test_the_login_form_remembers_the_member_by_default(): void
    {
        Livewire::test(Login::class)->assertSet('data.remember', true);
    }

    public function test_a_member_on_duty_gets_a_popup_with_a_link_to_fill_the_report(): void
    {
        $gomet = $this->user('Gomet');
        $this->actingAs($gomet);

        $page = Livewire::test(Dashboard::class)
            ->assertActionMounted('dutyToday')
            ->assertSee('You are on duty today')
            ->assertSee('Evening shift')
            ->assertSee('16:00–18:00');

        $shift = Shift::whereDate('date', '2026-11-22')->where('session', 'evening')->first();
        $page->assertSee('shift='.$shift->id, escape: false);
        $page->assertDontSee('Morning shift');
    }

    public function test_the_popup_shows_once_per_shift_in_a_session_and_not_to_others(): void
    {
        $this->actingAs($this->user('Gomet'));
        Livewire::test(Dashboard::class)->assertActionMounted('dutyToday');
        Livewire::test(Dashboard::class)->assertActionNotMounted('dutyToday');

        $this->actingAs($this->user('Awan')); // no shift today
        Livewire::test(Dashboard::class)->assertActionNotMounted('dutyToday');
    }

    public function test_no_popup_once_the_report_is_filled(): void
    {
        $gomet = $this->user('Gomet');
        $shift = Shift::whereDate('date', '2026-11-22')->where('session', 'evening')->first();
        $shift->report()->create(['performed_by_id' => $gomet->id, 'reported_by_id' => $gomet->id, 'eggs_collected' => 4]);

        $this->actingAs($gomet);
        Livewire::test(Dashboard::class)->assertActionNotMounted('dutyToday')->assertDontSee('You are on duty today');
    }

    public function test_no_popup_for_a_draft_month(): void
    {
        ScheduleMonth::first()->update(['status' => ScheduleStatus::Draft]);

        $this->actingAs($this->user('Gomet'));
        Livewire::test(Dashboard::class)->assertActionNotMounted('dutyToday')->assertDontSee('You are on duty today');
    }

    public function test_a_shift_later_today_shows_a_popup_without_a_report_button(): void
    {
        $this->travelTo('2026-11-22 09:00:00'); // Gomet's evening shift has not started

        $this->actingAs($this->user('Gomet'));
        Livewire::test(Dashboard::class)
            ->assertActionMounted('dutyToday')
            ->assertSee('Evening shift')
            ->assertSee('Upcoming')
            ->assertDontSee('Fill report');
    }

    public function test_guests_cannot_download_the_qr_code(): void
    {
        $this->get(route('qr.download'))->assertForbidden();
        $this->get(route('qr.poster'))->assertForbidden();
    }

    public function test_members_cannot_see_the_qr_code(): void
    {
        $this->actingAs($this->user('Awan'));
        $this->get(QrCode::getUrl())->assertForbidden();
        $this->get(route('qr.poster'))->assertForbidden();
        $this->get(route('qr.download'))->assertForbidden();
    }

    public function test_the_qr_code_points_at_the_configured_domain_not_at_the_page_it_was_opened_from(): void
    {
        $this->actingAs($this->user('Zul'));

        $this->assertSame('https://kk.kebunkomunal.com', QrCodeController::target());
        $this->get(QrCode::getUrl())->assertOk()->assertSee('https://kk.kebunkomunal.com');

        config(['kebun.qr_url' => 'https://example.org']);
        $this->assertSame('https://example.org', QrCodeController::target());
        $this->assertNotSame(QrCodeController::svg('https://kk.kebunkomunal.com'), QrCodeController::svg());
    }

    public function test_admins_get_a_qr_code_that_holds_just_the_app_address(): void
    {
        $this->actingAs($this->user('Zul'));
        $this->get(QrCode::getUrl())->assertOk()->assertSee('https://kk.kebunkomunal.com')->assertSee('<svg', escape: false);
        $this->get(route('qr.poster'))->assertOk()->assertSee('Remember me');

        $svg = $this->get(route('qr.download'))->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->getContent();
        $this->assertStringStartsWith('<?xml', $svg);
        $this->assertStringNotContainsString('password', strtolower($svg));
    }
}
