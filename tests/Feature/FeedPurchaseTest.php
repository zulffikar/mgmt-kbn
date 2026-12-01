<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\FeedPurchases\Pages\CreateFeedPurchase;
use App\Filament\Resources\FeedPurchases\Pages\EditFeedPurchase;
use App\Filament\Resources\FeedPurchases\Pages\ListFeedPurchases;
use App\Filament\Widgets\FeedLowBanner;
use App\Filament\Widgets\FeedOverview;
use App\Models\FeedPurchase;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\FeedRunningLow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class FeedPurchaseTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
    }

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    private function lot(string $bought, float $kg, ?string $start = null, ?string $end = null, ?int $price = null, ?string $notes = null): FeedPurchase
    {
        return FeedPurchase::create([
            'purchased_on' => $bought, 'quantity_kg' => $kg, 'price' => $price, 'notes' => $notes,
            'started_on' => $start, 'finished_on' => $end, 'created_by_id' => $this->user('Zul')->id,
        ]);
    }

    private function eggs(string $date, int $eggs): void
    {
        $zul = $this->user('Zul');
        Shift::whereDate('date', $date)->where('session', 'morning')->firstOrFail()
            ->report()->create(['performed_by_id' => $zul->id, 'reported_by_id' => $zul->id, 'eggs_collected' => $eggs]);
    }

    /** Two finished lots of 50 kg that lasted 10 days each (5 kg a day), then a 100 kg lot in use since 21 Nov. */
    private function history(): FeedPurchase
    {
        $this->lot('2026-10-31', 50, '2026-11-01', '2026-11-10', 500000);
        $this->lot('2026-11-10', 50, '2026-11-11', '2026-11-20', 500000);
        $this->eggs('2026-11-05', 20);
        $this->eggs('2026-11-15', 30);

        return $this->lot('2026-11-20', 100, '2026-11-21', null, 1000000, 'Merek rahasia');
    }

    public function test_a_lot_counts_both_its_first_and_last_day_and_the_figures_follow_from_it(): void
    {
        $this->history();

        $summary = FeedPurchase::summary();
        $this->assertSame(2, $summary['lots']);
        $this->assertEquals(10.0, $summary['avgDays']);
        $this->assertEquals(5.0, $summary['kgPerDay']);          // 100 kg over 20 days
        $this->assertEquals(50000.0, $summary['costPerDay']);    // 1,000,000 over 20 days
        $this->assertEquals(20000.0, $summary['costPerEgg']);    // 1,000,000 over 50 eggs in those days
    }

    public function test_the_forecast_uses_the_kilograms_so_a_bigger_lot_lasts_longer(): void
    {
        $lot = $this->history();

        $forecast = FeedPurchase::forecast();
        $this->assertTrue($forecast['lot']->is($lot));
        $this->assertSame(20, $forecast['expectedDays']);          // 100 kg at 5 kg a day
        $this->assertSame('2026-12-10', $forecast['endsOn']->toDateString());
        $this->assertSame(9, $forecast['daysLeft']);
        $this->assertSame(11, $lot->daysUsed());                   // 21 Nov to 1 Dec

        $this->assertNull(FeedPurchase::query()->delete() ? FeedPurchase::forecast() : null);
    }

    public function test_there_is_no_forecast_before_a_lot_has_finished(): void
    {
        $this->lot('2026-11-20', 100, '2026-11-21');

        $this->assertNull(FeedPurchase::forecast());
    }

    public function test_an_admin_records_a_purchase_and_starts_and_finishes_it(): void
    {
        $this->actingAs($this->user('Zul'));

        Livewire::test(CreateFeedPurchase::class)
            ->fillForm(['purchased_on' => '2026-11-28', 'quantity_kg' => 75, 'price' => 900000, 'notes' => 'Toko A'])
            ->call('create')->assertHasNoFormErrors();
        $lot = FeedPurchase::sole();
        $this->assertSame(1.0 * 75, $lot->quantity_kg);
        $this->assertSame($this->user('Zul')->id, $lot->created_by_id);
        $this->assertSame(FeedPurchase::BOUGHT, $lot->status());

        Livewire::test(ListFeedPurchases::class)
            ->callTableAction('startFeed', $lot, ['on' => '2026-11-29'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(FeedPurchase::IN_USE, $lot->refresh()->status());

        Livewire::test(ListFeedPurchases::class)
            ->assertTableActionHidden('startFeed', $lot)
            ->callTableAction('finishFeed', $lot, ['on' => '2026-11-30']);
        $this->assertSame(2, $lot->refresh()->daysUsed());
        $this->assertSame(FeedPurchase::FINISHED, $lot->status());
    }

    public function test_only_one_lot_is_in_use_and_dates_must_make_sense(): void
    {
        $first = $this->lot('2026-11-20', 50, '2026-11-21');
        $second = $this->lot('2026-11-25', 50);

        $this->assertThrowsMessage('Another lot is still in use', fn () => $second->start('2026-11-26'));
        $first->finish('2026-11-30');
        $this->assertThrowsMessage('cannot start before the purchase date', fn () => $second->start('2026-11-24'));
        $this->assertThrowsMessage('cannot be in the future', fn () => $second->start('2026-12-05'));
        $this->assertThrowsMessage('cannot finish before it started', fn () => $this->lot('2026-11-01', 5, '2026-11-02')->finish('2026-11-01'));
        $this->assertThrowsMessage('Only a lot in use', fn () => $second->finish('2026-11-30'));
        $this->assertNull($second->refresh()->started_on);
    }

    private function assertThrowsMessage(string $contains, \Closure $do): void
    {
        try {
            $do();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString($contains, $e->getMessage());

            return;
        }

        $this->fail("Expected a RuntimeException containing \"{$contains}\".");
    }

    public function test_members_see_how_long_each_lot_lasted_but_never_amounts_prices_or_notes(): void
    {
        $this->history();
        $this->actingAs($this->user('Awan'));

        Livewire::test(ListFeedPurchases::class)
            ->assertSeeText('Lasted 10 days')
            ->assertSeeText('In use · day 11')
            ->assertSeeText('Opened 21 Nov')
            ->assertDontSeeText('kg')
            ->assertDontSeeText('Rp')
            ->assertDontSeeText('500.000')
            ->assertDontSeeText('Merek rahasia')
            ->assertActionHidden('create')
            ->assertTableActionHidden('startFeed', FeedPurchase::first())
            ->assertTableActionHidden('finishFeed', FeedPurchase::running()->first())
            ->assertTableActionHidden('edit', FeedPurchase::first());

        Livewire::test(FeedOverview::class)
            ->assertSeeText('Lasts on average')
            ->assertSeeText('10 days')
            ->assertSeeText('about 9 days left')
            ->assertDontSeeText('Rp')
            ->assertDontSeeText('kg a day')
            ->assertDontSeeText('Cost per day');
    }

    public function test_admins_also_see_amounts_prices_notes_and_costs(): void
    {
        $this->history();
        $this->actingAs($this->user('Zul'));

        Livewire::test(ListFeedPurchases::class)
            ->assertSeeText('50 kg')
            ->assertSeeText('Rp 500.000')
            ->assertSeeText('Merek rahasia');

        Livewire::test(FeedOverview::class)
            ->assertSeeText('5 kg a day')
            ->assertSeeText('Cost per day')
            ->assertSeeText('Rp 50.000')
            ->assertSeeText('Rp 20.000 per egg');
    }

    public function test_members_cannot_create_edit_or_delete_anything(): void
    {
        $lot = $this->lot('2026-11-20', 50);
        $this->actingAs($this->user('Awan'));

        Livewire::test(ListFeedPurchases::class)->assertSuccessful();
        $this->get(CreateFeedPurchase::getUrl())->assertForbidden();
        $this->get(EditFeedPurchase::getUrl(['record' => $lot]))->assertForbidden();
    }

    public function test_the_form_needs_a_date_and_an_amount_but_not_a_price_and_refuses_nonsense(): void
    {
        $this->actingAs($this->user('Zul'));

        Livewire::test(CreateFeedPurchase::class)
            ->fillForm(['purchased_on' => null, 'quantity_kg' => null])
            ->call('create')
            ->assertHasFormErrors(['purchased_on' => 'required', 'quantity_kg' => 'required']);

        Livewire::test(CreateFeedPurchase::class)
            ->fillForm(['purchased_on' => '2026-12-09', 'quantity_kg' => -5])
            ->call('create')
            ->assertHasFormErrors(['purchased_on', 'quantity_kg']);

        Livewire::test(CreateFeedPurchase::class)
            ->fillForm(['purchased_on' => '2026-11-30', 'quantity_kg' => 25])
            ->call('create')->assertHasNoFormErrors();
        $this->assertNull(FeedPurchase::sole()->price);
    }

    public function test_the_admins_are_told_once_when_the_feed_is_about_to_run_out(): void
    {
        $this->history();
        Notification::fake();

        $this->assertSame(0, FeedPurchase::notifyIfLow(), '9 days left is more than the 5-day warning');
        Notification::assertNothingSent();

        $this->travelTo('2026-12-06 07:00:00'); // 4 days left
        $this->assertSame(2, FeedPurchase::notifyIfLow()); // Zul and Muflih
        Notification::assertSentTo([$this->user('Zul'), $this->user('Muflih')], FeedRunningLow::class);
        Notification::assertNotSentTo($this->user('Awan'), FeedRunningLow::class);

        $this->assertSame(0, FeedPurchase::notifyIfLow(), 'only once per lot');
        Notification::assertCount(2);
    }

    public function test_the_warning_period_is_a_setting_and_the_dashboard_banner_is_for_admins(): void
    {
        $this->history();
        $this->actingAs($this->user('Zul'));
        $this->assertFalse(FeedLowBanner::canView());

        Livewire::test(ManageSettings::class)->fillForm(['feed_warn_days' => 10])->call('save')->assertHasNoFormErrors();
        $this->assertSame(10, FeedPurchase::warnDays());
        $this->assertTrue(FeedLowBanner::canView());
        Livewire::test(FeedLowBanner::class)->assertSeeText('Feed is running low')->assertSeeText('about 9 days');

        $this->actingAs($this->user('Awan'));
        $this->assertFalse(FeedLowBanner::canView());
    }
}
