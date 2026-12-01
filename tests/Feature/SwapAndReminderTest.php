<?php

namespace Tests\Feature;

use App\Enums\ScheduleStatus;
use App\Enums\SwapStatus;
use App\Filament\Resources\Shifts\Pages\ListShifts;
use App\Filament\Resources\SwapRequests\Pages\ListSwapRequests;
use App\Models\ScheduleMonth;
use App\Models\Shift;
use App\Models\SwapRequest;
use App\Models\User;
use App\Notifications\SchedulePublished;
use App\Notifications\ShiftReminder;
use App\Notifications\SwapRequested;
use App\Notifications\SwapRequestUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class SwapAndReminderTest extends TestCase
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

    private function shift(string $date, string $session): Shift
    {
        return Shift::whereDate('date', $date)->where('session', $session)->firstOrFail();
    }

    /** Hernu has 24 Nov morning; Ferandy has 24 Nov evening (see the November schedule). */
    private function ask(?Shift $inReturn = null): SwapRequest
    {
        return SwapRequest::ask($this->member('Hernu'), $this->shift('2026-11-24', 'morning'), $this->member('Ferandy'), $inReturn, 'Family event');
    }

    public function test_a_member_can_ask_for_a_swap_from_a_row_on_the_schedule(): void
    {
        $hernu = $this->member('Hernu');
        $ferandy = $this->member('Ferandy');
        $mine = $this->shift('2026-11-24', 'morning');
        $notMine = $this->shift('2026-11-24', 'evening');
        $this->actingAs($hernu);

        Livewire::test(ListShifts::class, ['tableFilters' => ['upcoming' => ['isActive' => false]]])
            ->set('activeTab', 'everyone')
            ->assertTableActionVisible('swap', $mine)
            ->assertTableActionHidden('swap', $notMine)
            ->callTableAction('swap', $mine, ['recipient_id' => $ferandy->id]);

        $swap = SwapRequest::sole();
        $this->assertSame($mine->id, $swap->requester_shift_id);
        $this->assertSame($ferandy->id, $swap->recipient_id);
        Notification::assertSentTo($ferandy, SwapRequested::class);
    }

    public function test_swaps_read_from_the_viewers_side(): void
    {
        $this->ask($this->shift('2026-11-24', 'evening'));

        $this->actingAs($this->member('Ferandy'));
        Livewire::test(ListSwapRequests::class)
            ->assertSeeText('Pak Hernu asks you to take Tue, 24 Nov · Morning')
            // Ferandy's own evening shift goes to Hernu, so it is not "you take".
            ->assertSeeText('In return Pak Hernu takes your Tue, 24 Nov · Evening');

        $this->actingAs($this->member('Hernu'));
        Livewire::test(ListSwapRequests::class)
            ->assertSeeText('You asked Pak Ferandy to take Tue, 24 Nov · Morning')
            ->assertSeeText('In return you take Tue, 24 Nov · Evening');
    }

    public function test_asking_notifies_the_recipient_and_changes_nothing_until_accepted(): void
    {
        $this->actingAs($this->member('Hernu'));
        $ferandy = $this->member('Ferandy');

        Livewire::test(ListSwapRequests::class)
            ->callAction('request', [
                'shift_id' => $this->shift('2026-11-24', 'morning')->id,
                'recipient_id' => $ferandy->id,
                'in_return_id' => $this->shift('2026-11-24', 'evening')->id,
                'message' => 'Family event',
            ])
            ->assertHasNoActionErrors();

        Notification::assertSentTo($ferandy, SwapRequested::class);
        $this->assertSame('Hernu', $this->shift('2026-11-24', 'morning')->assignedUser->name);
        $this->assertSame(SwapStatus::Pending, SwapRequest::sole()->status);
    }

    public function test_accepting_swaps_both_shifts_and_tells_the_requester(): void
    {
        $swap = $this->ask($this->shift('2026-11-24', 'evening'));
        $this->shift('2026-11-24', 'morning')->update(['reminded_at' => now()]);

        $this->actingAs($this->member('Ferandy'));
        Livewire::test(ListSwapRequests::class)->callTableAction('accept', $swap);

        $this->assertSame('Ferandy', $this->shift('2026-11-24', 'morning')->assignedUser->name);
        $this->assertSame('Hernu', $this->shift('2026-11-24', 'evening')->assignedUser->name);
        $this->assertNull($this->shift('2026-11-24', 'morning')->reminded_at, 'The new member needs their own reminder');
        $this->assertSame(SwapStatus::Accepted, $swap->refresh()->status);
        Notification::assertSentTo($this->member('Hernu'), SwapRequestUpdated::class);
    }

    public function test_a_takeover_without_a_shift_in_return_moves_only_the_requesters_shift(): void
    {
        $swap = $this->ask();
        $swap->accept();

        $this->assertSame('Ferandy', $this->shift('2026-11-24', 'morning')->assignedUser->name);
        $this->assertSame('Ferandy', $this->shift('2026-11-24', 'evening')->assignedUser->name);
    }

    public function test_declining_leaves_the_schedule_alone(): void
    {
        $swap = $this->ask();
        $swap->decline();

        $this->assertSame(SwapStatus::Declined, $swap->refresh()->status);
        $this->assertSame('Hernu', $this->shift('2026-11-24', 'morning')->assignedUser->name);
        Notification::assertSentTo($this->member('Hernu'), SwapRequestUpdated::class);
    }

    public function test_only_the_recipient_can_accept_and_only_the_requester_can_cancel(): void
    {
        $swap = $this->ask();

        $this->actingAs($this->member('Hernu'));
        Livewire::test(ListSwapRequests::class)
            ->assertTableActionHidden('accept', $swap)
            ->assertTableActionVisible('cancel', $swap);

        $this->actingAs($this->member('Ferandy'));
        Livewire::test(ListSwapRequests::class)
            ->assertTableActionVisible('accept', $swap)
            ->assertTableActionHidden('cancel', $swap);

        $this->actingAs($this->member('Awan'));
        Livewire::test(ListSwapRequests::class)->assertCanNotSeeTableRecords([$swap]);
    }

    public function test_a_request_cancels_itself_when_an_admin_reassigned_the_shift_meanwhile(): void
    {
        $swap = $this->ask();
        $this->shift('2026-11-24', 'morning')->update(['assigned_user_id' => $this->member('Awan')->id]);

        try {
            $swap->accept();
            $this->fail('Accepting a stale request should fail');
        } catch (\RuntimeException) {
        }

        $this->assertSame(SwapStatus::Cancelled, $swap->refresh()->status);
        $this->assertSame('Awan', $this->shift('2026-11-24', 'morning')->assignedUser->name);
    }

    public function test_requests_expire_when_the_shift_starts(): void
    {
        $swap = $this->ask();

        $this->travelTo('2026-11-24 04:59:00');
        $this->assertSame(0, SwapRequest::expireStale());

        $this->travelTo('2026-11-24 05:00:00');
        $this->assertSame(1, SwapRequest::expireStale());
        $this->assertSame(SwapStatus::Expired, $swap->refresh()->status);
        Notification::assertSentTo($this->member('Hernu'), SwapRequestUpdated::class);

        $this->expectException(\RuntimeException::class);
        $swap->accept();
    }

    public function test_invalid_requests_are_refused(): void
    {
        $hernu = $this->member('Hernu');
        $shift = $this->shift('2026-11-24', 'morning');

        $cases = [
            'someone else\'s shift' => fn () => SwapRequest::ask($this->member('Awan'), $shift, $this->member('Ferandy')),
            'to yourself' => fn () => SwapRequest::ask($hernu, $shift, $hernu),
            'a shift that already started' => fn () => SwapRequest::ask(
                $this->member('Truong'), $this->shift('2026-11-22', 'morning'), $this->member('Ferandy')),
            'a return shift that is not theirs' => fn () => SwapRequest::ask($hernu, $shift, $this->member('Ferandy'), $shift),
        ];

        foreach ($cases as $name => $try) {
            try {
                $try();
                $this->fail("Should refuse: {$name}");
            } catch (\RuntimeException) {
                $this->assertSame(0, SwapRequest::count(), $name);
            }
        }

        $this->ask();
        $this->expectException(\RuntimeException::class); // duplicate open request for the same shift
        $this->ask();
    }

    // ---- manual "Remind" ---------------------------------------------------------------

    public function test_anyone_can_remind_the_member_on_a_shift_and_the_email_says_who_asked(): void
    {
        $shift = $this->shift('2026-11-22', 'evening'); // Gomet's, in progress, no report
        $gomet = $shift->assignedUser;
        $awan = $this->member('Awan');
        $this->actingAs($awan);

        Livewire::test(ListShifts::class)
            ->set('activeTab', 'everyone')
            ->assertTableActionVisible('remind', $shift)
            ->callTableAction('remind', $shift);

        Notification::assertSentTo($gomet, ShiftReminder::class, fn (ShiftReminder $n) => $n->askedBy?->is($awan) && $n->shift->is($shift));
        $this->assertNotNull($shift->refresh()->manual_reminded_at);
    }

    public function test_a_shift_can_be_reminded_once_an_hour_by_anyone(): void
    {
        $shift = $this->shift('2026-11-22', 'evening');
        $gomet = $shift->assignedUser;

        $this->assertTrue($shift->remind($this->member('Awan')));
        $this->assertFalse($shift->refresh()->remind($this->member('Hernu')), 'a second person, same hour');
        Notification::assertSentToTimes($gomet, ShiftReminder::class, 1);
        $this->assertSame('18:00', $shift->remindableAgainAt()->format('H:i'));

        $this->travel(59)->minutes();
        $this->assertFalse($shift->refresh()->remind($this->member('Hernu')));

        $this->travel(2)->minutes();
        $this->assertTrue($shift->refresh()->remind($this->member('Hernu')));
        Notification::assertSentToTimes($gomet, ShiftReminder::class, 2);
    }

    public function test_the_remind_button_is_hidden_for_my_own_shift_a_reported_shift_and_a_finished_shift(): void
    {
        $mine = $this->shift('2026-11-22', 'evening');
        $this->actingAs($mine->assignedUser);
        $list = fn () => Livewire::test(ListShifts::class)->set('activeTab', 'everyone');

        $list()->assertTableActionHidden('remind', $mine);

        $this->actingAs($this->member('Awan'));
        $mine->report()->create(['performed_by_id' => $mine->assigned_user_id, 'reported_by_id' => $mine->assigned_user_id, 'eggs_collected' => 1]);
        $list()->assertTableActionHidden('remind', $mine->refresh());

        $ended = $this->shift('2026-11-22', 'morning');
        $list()->assertTableActionHidden('remind', $ended);
    }

    public function test_remind_is_disabled_during_the_hour_after_a_reminder(): void
    {
        $shift = $this->shift('2026-11-22', 'evening');
        $this->actingAs($this->member('Awan'));
        $shift->remind($this->member('Hernu'));

        Livewire::test(ListShifts::class)->set('activeTab', 'everyone')->assertTableActionDisabled('remind', $shift->refresh());
    }

    public function test_reminders_go_out_once_at_the_configured_time(): void
    {
        // 24 Nov morning (Hernu) is reminded on 23 Nov at 19:00; 23 Nov evening (Rizal) on 23 Nov at 09:00.
        $this->travelTo('2026-11-23 08:59:00');
        $this->artisan('shifts:remind')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travelTo('2026-11-23 09:00:00');
        $this->artisan('shifts:remind');
        Notification::assertSentTo($this->member('Rizal'), ShiftReminder::class);
        Notification::assertCount(1);

        $this->travelTo('2026-11-23 19:00:00');
        $this->artisan('shifts:remind');
        $this->artisan('shifts:remind');
        Notification::assertSentTo($this->member('Hernu'), ShiftReminder::class);
        Notification::assertCount(2); // 24 Nov evening (Ferandy) is not due until 24 Nov 09:00
    }

    public function test_no_reminder_for_a_shift_that_already_started_or_a_draft_month(): void
    {
        $this->travelTo('2026-11-23 06:00:00'); // 23 Nov morning is in progress, never reminded
        $this->artisan('shifts:remind');
        Notification::assertNotSentTo($this->member('Achan'), ShiftReminder::class);

        ScheduleMonth::first()->update(['status' => ScheduleStatus::Draft]);
        $this->travelTo('2026-11-23 19:00:00');
        $this->artisan('shifts:remind');
        Notification::assertNothingSent();
    }

    public function test_publishing_a_month_emails_each_member_once(): void
    {
        $month = ScheduleMonth::first();
        $month->update(['status' => ScheduleStatus::Draft, 'published_at' => null]);

        $month->publish();

        $this->assertSame(ScheduleStatus::Published, $month->refresh()->status);
        Notification::assertSentTimes(SchedulePublished::class, 10);
        Notification::assertSentTo($this->member('Awan'), SchedulePublished::class);
    }
}
