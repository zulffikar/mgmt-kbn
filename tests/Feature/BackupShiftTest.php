<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Shifts\Pages\ListShifts;
use App\Filament\Widgets\MyNextShifts;
use App\Models\Shift;
use App\Models\SwapRequest;
use App\Models\User;
use App\Notifications\ShiftBackupChanged;
use App\Notifications\ShiftReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Any member can cover another member's shift while they are away; the assigned member stays the owner. */
class BackupShiftTest extends TestCase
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

    /** Hernu's 24 Nov morning. */
    private function hernusShift(): Shift
    {
        return $this->shift('2026-11-24', 'morning');
    }

    private function list(): Testable
    {
        return Livewire::test(ListShifts::class)->set('activeTab', 'everyone');
    }

    public function test_a_member_covers_someone_elses_shift_without_approval_and_the_owner_is_told(): void
    {
        $shift = $this->hernusShift();
        $awan = $this->member('Awan');
        $this->actingAs($awan);

        $this->list()->assertTableActionVisible('cover', $shift)
            ->callTableAction('cover', $shift, ['backup_note' => 'Out of town'])
            ->assertNotified('You are the backup');

        $shift->refresh();
        $this->assertSame($awan->id, $shift->backup_user_id);
        $this->assertSame($this->member('Hernu')->id, $shift->assigned_user_id, 'the owner stays assigned');
        $this->assertSame('Out of town', $shift->backup_note);
        Notification::assertSentTo($this->member('Hernu'), ShiftBackupChanged::class, fn ($n) => $n->backup->is($awan) && ! $n->removed);
        Notification::assertNotSentTo($awan, ShiftBackupChanged::class);
        $this->assertDatabaseHas('activity_log', ['description' => 'backup set', 'subject_id' => $shift->id, 'causer_id' => $awan->id]);
    }

    public function test_nobody_can_cover_their_own_shift_and_a_taken_backup_is_not_replaced_by_a_member(): void
    {
        $shift = $this->hernusShift();
        $this->actingAs($this->member('Hernu'));
        $this->list()->assertTableActionHidden('cover', $shift);

        $shift->setBackup($this->member('Awan'), $this->member('Awan'));

        $this->actingAs($this->member('Dito'));
        $this->list()->assertTableActionHidden('cover', $shift->refresh());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('already the backup');
        $shift->setBackup($this->member('Dito'), $this->member('Dito'));
    }

    public function test_the_assigned_member_cannot_be_their_own_backup_and_an_inactive_member_cannot_cover(): void
    {
        $shift = $this->hernusShift();

        try {
            $shift->setBackup($this->member('Hernu'), $this->member('Zul'), replace: true);
            $this->fail('own backup accepted');
        } catch (RuntimeException) {
        }

        $dito = $this->member('Dito');
        $dito->update(['is_active' => false]);
        $this->expectException(RuntimeException::class);
        $shift->setBackup($dito, $this->member('Zul'), replace: true);
    }

    public function test_an_admin_names_any_member_and_can_replace_a_backup(): void
    {
        $shift = $this->hernusShift();
        $zul = $this->member('Zul');
        $this->actingAs($zul);

        $this->list()->callTableAction('cover', $shift, ['backup_user_id' => $this->member('Dito')->id]);
        $this->assertSame($this->member('Dito')->id, $shift->refresh()->backup_user_id);
        Notification::assertSentTo($this->member('Hernu'), ShiftBackupChanged::class);
        Notification::assertSentTo($this->member('Dito'), ShiftBackupChanged::class);

        $this->list()->assertTableActionVisible('cover', $shift)->callTableAction('cover', $shift, ['backup_user_id' => $this->member('Gomet')->id]);
        $this->assertSame($this->member('Gomet')->id, $shift->refresh()->backup_user_id);
    }

    public function test_the_backup_the_owner_and_an_admin_can_remove_it_but_a_stranger_cannot(): void
    {
        $shift = $this->hernusShift();
        $shift->setBackup($this->member('Awan'), $this->member('Awan'));

        $this->actingAs($this->member('Dito'));
        $this->list()->assertTableActionHidden('removeBackup', $shift->refresh());

        $this->actingAs($this->member('Hernu'));
        $this->list()->assertTableActionVisible('removeBackup', $shift);

        $this->actingAs($this->member('Awan'));
        $this->list()->assertTableActionVisible('removeBackup', $shift)->callTableAction('removeBackup', $shift);

        $shift->refresh();
        $this->assertNull($shift->backup_user_id);
        $this->assertNull($shift->backup_note);
        Notification::assertSentTo($this->member('Hernu'), ShiftBackupChanged::class, fn ($n) => $n->removed);
        Notification::assertNotSentTo($this->member('Awan'), ShiftBackupChanged::class, fn ($n) => $n->removed);
    }

    public function test_a_shift_with_a_report_or_that_has_ended_cannot_get_a_backup(): void
    {
        $this->actingAs($this->member('Awan'));
        $ended = $this->shift('2026-11-22', 'morning');
        $this->list()->assertTableActionHidden('cover', $ended);

        $reported = $this->hernusShift();
        $reported->report()->create(['performed_by_id' => $reported->assigned_user_id, 'reported_by_id' => $reported->assigned_user_id, 'eggs_collected' => 1]);
        $this->list()->assertTableActionHidden('cover', $reported->refresh());

        $this->expectException(RuntimeException::class);
        $reported->setBackup($this->member('Awan'), $this->member('Awan'));
    }

    public function test_both_the_owner_and_the_backup_get_the_automatic_reminder_and_a_late_backup_is_reminded_too(): void
    {
        $shift = $this->hernusShift();
        $this->travelTo('2026-11-23 19:00:00'); // when Hernu's 24 Nov morning shift is reminded
        $this->artisan('shifts:remind');
        Notification::assertSentToTimes($this->member('Hernu'), ShiftReminder::class, 1);

        $shift->refresh()->setBackup($this->member('Awan'), $this->member('Awan'));
        $this->artisan('shifts:remind');

        Notification::assertSentTo($this->member('Awan'), ShiftReminder::class, fn ($n) => $n->shift->is($shift));
        $this->artisan('shifts:remind');
        Notification::assertSentToTimes($this->member('Awan'), ShiftReminder::class, 1);
    }

    public function test_remind_goes_to_the_backup_when_there_is_one_and_is_hidden_for_the_backup_themselves(): void
    {
        $shift = $this->hernusShift();
        $shift->setBackup($this->member('Awan'), $this->member('Awan'));
        $this->travelTo('2026-11-23 20:00:00');

        $this->assertTrue($shift->refresh()->remind($this->member('Dito')));
        Notification::assertSentTo($this->member('Awan'), ShiftReminder::class, fn ($n) => $n->askedBy?->is($this->member('Dito')));
        Notification::assertNotSentTo($this->member('Hernu'), ShiftReminder::class);

        $this->actingAs($this->member('Awan'));
        $this->list()->assertTableActionHidden('remind', $shift);
    }

    public function test_the_backup_sees_the_shift_in_mine_my_next_shifts_and_the_duty_pop_up(): void
    {
        $shift = $this->hernusShift();
        $shift->setBackup($this->member('Awan'), $this->member('Awan'));
        $awan = $this->member('Awan');
        $this->actingAs($awan);

        Livewire::test(ListShifts::class)->set('activeTab', 'mine')->assertCanSeeTableRecords([$shift]);
        Livewire::test(MyNextShifts::class)->assertCanSeeTableRecords([$shift]);

        $this->travelTo('2026-11-24 06:00:00');
        session(['onboarding_shown' => true]);
        Livewire::test(Dashboard::class)->assertActionMounted('dutyToday');

        $this->actingAs($this->member('Hernu'));
        Livewire::test(MyNextShifts::class)->assertCanSeeTableRecords([$shift]); // the owner still sees it
    }

    public function test_the_report_the_backup_fills_counts_as_covered(): void
    {
        $shift = $this->hernusShift();
        $shift->setBackup($this->member('Awan'), $this->member('Awan'));
        $report = $shift->report()->create(['performed_by_id' => $this->member('Awan')->id, 'reported_by_id' => $this->member('Awan')->id, 'eggs_collected' => 3]);

        $this->assertSame('Covered', $shift->refresh()->status()->getLabel());
        $this->assertNotNull($report);
    }

    public function test_a_swap_hands_the_shift_over_without_the_old_backup(): void
    {
        $shift = $this->hernusShift();
        $shift->setBackup($this->member('Awan'), $this->member('Awan'));

        $swap = SwapRequest::ask($this->member('Hernu'), $shift->refresh(), $this->member('Ferandy'));
        $swap->accept();

        $shift->refresh();
        $this->assertSame($this->member('Ferandy')->id, $shift->assigned_user_id);
        $this->assertNull($shift->backup_user_id);
    }
}
