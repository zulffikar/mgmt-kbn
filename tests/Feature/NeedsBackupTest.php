<?php

namespace Tests\Feature;

use App\Filament\Pages\Duty;
use App\Filament\Pages\EditProfile;
use App\Filament\Resources\ShiftReports\ShiftReportResource;
use App\Filament\Resources\Shifts\Pages\ListShifts;
use App\Filament\Resources\Shifts\Tables\ShiftRow;
use App\Filament\Widgets\NeedsBackupBanner;
use App\Models\Shift;
use App\Models\SwapRequest;
use App\Models\User;
use App\Notifications\BackupNeeded;
use App\Notifications\ShiftBackupChanged;
use App\Notifications\SwapRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** "Need a backup" for one shift, or an Away period: everyone is told, and the first to Cover takes it. */
class NeedsBackupTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-22 17:00:00');
        Notification::fake();
    }

    private function member(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    public function test_a_member_asks_for_a_backup_everyone_else_is_told_and_the_first_cover_takes_it(): void
    {
        $hernu = $this->member('Hernu');
        $shift = Shift::whereDate('date', '2026-11-24')->where('session', 'morning')->firstOrFail();
        $this->assertSame($hernu->id, $shift->assigned_user_id);

        $this->actingAs($this->member('Awan'));
        Livewire::test(ListShifts::class)->set('activeTab', 'everyone')->assertTableActionHidden('requestBackup', $shift);

        $this->actingAs($hernu);
        Livewire::test(ListShifts::class)->callTableAction('requestBackup', $shift, ['note' => 'Ke Bandung']);

        $others = User::where('is_active', true)->whereKeyNot($hernu->id)->get();
        Notification::assertSentTo($others, BackupNeeded::class, fn (BackupNeeded $n) => $n->shifts->pluck('id')->all() === [$shift->id] && $n->note === 'Ke Bandung');
        Notification::assertNotSentTo($hernu, BackupNeeded::class);
        $this->assertSame('Needs backup', ShiftRow::badge($shift->refresh()));

        // The owner sees the banner, but no Cover on their own shift.
        Livewire::test(NeedsBackupBanner::class)->assertSee('Ke Bandung')->assertDontSee('(be the backup)');

        $this->actingAs($this->member('Awan'));
        $this->assertSame([$shift->id], NeedsBackupBanner::shifts()->pluck('id')->all());
        Livewire::test(NeedsBackupBanner::class)
            ->assertSee('Ke Bandung')
            ->callAction('cover', arguments: ['shift' => $shift->id]);

        $this->assertSame($this->member('Awan')->id, $shift->refresh()->backup_user_id);
        $this->assertTrue(NeedsBackupBanner::shifts()->isEmpty(), 'Covered shifts leave the banner');
        $this->assertFalse(NeedsBackupBanner::canView());
        Notification::assertSentTo($hernu, ShiftBackupChanged::class);
    }

    public function test_anyone_can_offer_a_swap_from_the_alert_and_it_clears_once_the_owner_accepts(): void
    {
        $hernu = $this->member('Hernu');
        $awan = $this->member('Awan');
        $shift = Shift::whereDate('date', '2026-11-24')->where('session', 'morning')->firstOrFail();
        $shift->requestBackup($hernu, 'Ke Bandung');
        $mine = Shift::where('assigned_user_id', $awan->id)->whereDate('date', '>', '2026-11-24')->chronological()->firstOrFail();

        $this->actingAs($awan);
        Livewire::test(NeedsBackupBanner::class)
            ->callAction('offerSwap', ['shift_id' => $mine->id], ['shift' => $shift->id]);

        $swap = SwapRequest::sole();
        $this->assertSame([$awan->id, $mine->id, $hernu->id, $shift->id], [$swap->requester_id, $swap->requester_shift_id, $swap->recipient_id, $swap->recipient_shift_id]);
        Notification::assertSentTo($hernu, SwapRequested::class);

        $swap->accept();
        $this->assertSame($awan->id, $shift->refresh()->assigned_user_id);
        $this->assertSame($hernu->id, $mine->refresh()->assigned_user_id);
        $this->assertFalse($shift->needsBackup(), 'The swapped shift no longer asks for a backup');
        $this->assertTrue(NeedsBackupBanner::shifts()->isEmpty());
    }

    public function test_the_member_can_cancel_their_request(): void
    {
        $hernu = $this->member('Hernu');
        $shift = Shift::whereDate('date', '2026-11-24')->where('session', 'morning')->firstOrFail();
        $shift->requestBackup($hernu, null);

        $this->actingAs($hernu);
        Livewire::test(ListShifts::class)->callTableAction('cancelBackupRequest', $shift);

        $this->assertFalse($shift->refresh()->needsBackup());
        $this->assertNull(ShiftRow::badge($shift));
    }

    public function test_an_away_period_flags_only_the_shifts_inside_it_and_tells_everyone_once(): void
    {
        $rizal = $this->member('Rizal');
        $own = Shift::where('assigned_user_id', $rizal->id)->whereDate('date', '>=', '2026-11-23')->chronological()->get();
        $this->assertGreaterThanOrEqual(2, $own->count());
        [$inside, $after] = [$own[0], $own[1]];

        $this->actingAs($rizal);
        Livewire::test(EditProfile::class)
            ->fillForm(['away_from' => $inside->date->toDateString(), 'away_until' => $inside->date->toDateString(), 'away_note' => 'Ke Surabaya'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($inside->refresh()->needsBackup());
        $this->assertFalse($after->refresh()->needsBackup(), 'A shift after the Away period is not flagged');
        $this->assertStringContainsString('Ke Surabaya', $inside->backupReason());
        Notification::assertSentTo($this->member('Awan'), BackupNeeded::class, fn (BackupNeeded $n) => $n->shifts->pluck('id')->all() === [$inside->id]);
        Notification::assertNotSentTo($rizal, BackupNeeded::class);

        // Saving the profile again without changing the dates does not send it again.
        Notification::fake();
        Livewire::test(EditProfile::class)->fillForm(['name' => 'Rizal'])->call('save')->assertHasNoFormErrors();
        Notification::assertNothingSent();
    }

    public function test_the_action_button_opens_the_running_shifts_report_or_shows_what_is_next(): void
    {
        // Gomet's 22 Nov evening shift runs now (16:00–18:00) and has no report.
        $gomet = $this->member('Gomet');
        $shift = Shift::whereDate('date', '2026-11-22')->where('session', 'evening')->firstOrFail();
        $this->assertSame($gomet->id, $shift->assigned_user_id);

        $this->actingAs($gomet);
        $this->assertSame(ShiftReportResource::getUrl('create', ['shift' => $shift->id]), Duty::buttonUrl());

        $this->actingAs($this->member('Awan'));
        $this->assertSame(Duty::getUrl(), Duty::buttonUrl());
        $next = Shift::where('assigned_user_id', $this->member('Awan')->id)->whereDate('date', '>', '2026-11-22')->chronological()->firstOrFail();
        $this->get(Duty::getUrl())->assertOk()->assertSee('No shift for you today')->assertSee('Next: '.$next->date->format('D j M'))
            ->assertSee('Need a backup')
            ->assertDontSee('Cancel backup request', false); // only after asking for a backup

        $this->flushSession();
        $this->actingAs($this->member('Muflih'));
        $this->get(Duty::getUrl())->assertOk()->assertSee('You are not on the schedule')->assertSee($gomet->display_name);
    }
}
