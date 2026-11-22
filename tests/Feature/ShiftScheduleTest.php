<?php

namespace Tests\Feature;

use App\Enums\ScheduleStatus;
use App\Enums\ShiftStatus;
use App\Filament\Resources\ShiftReports\Pages\CreateShiftReport;
use App\Filament\Resources\Shifts\Pages\EditShift;
use App\Filament\Resources\Shifts\Pages\ListShifts;
use App\Models\ScheduleMonth;
use App\Models\Shift;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShiftScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // During the evening shift of 22 Nov 2026 (Truong morning, Gomet evening).
        $this->travelTo('2026-11-22 17:00:00');
    }

    private function member(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    private function shift(string $date, string $session): Shift
    {
        return Shift::whereDate('date', $date)->where('session', $session)->firstOrFail();
    }

    public function test_a_member_can_report_a_shift_assigned_to_someone_else_and_it_shows_as_covered(): void
    {
        $awan = $this->member('Awan');
        $shift = $this->shift('2026-11-22', 'evening');
        $this->assertSame('Gomet', $shift->assignedUser->name);

        $this->actingAs($awan);
        Livewire::test(CreateShiftReport::class)
            ->fillForm([
                'shift_id' => $shift->id,
                'performed_by_id' => $awan->id,
                'tasks' => Task::pluck('id')->all(),
                'eggs_collected' => 14,
                'notes' => '1 ayam terlihat lemas',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $report = $shift->refresh()->report;
        $this->assertSame($awan->id, $report->reported_by_id);
        $this->assertSame(14, $report->eggs_collected);
        $this->assertCount(2, $report->tasks);
        $this->assertSame(ShiftStatus::Covered, $shift->status());
    }

    public function test_a_shift_can_only_have_one_report(): void
    {
        $zul = $this->member('Zul');
        $shift = $this->shift('2026-11-22', 'morning');
        $shift->report()->create(['performed_by_id' => $shift->assigned_user_id, 'reported_by_id' => $zul->id, 'eggs_collected' => 5]);

        $this->actingAs($zul);
        Livewire::test(CreateShiftReport::class)
            ->fillForm(['shift_id' => $shift->id, 'performed_by_id' => $zul->id, 'eggs_collected' => 3])
            ->call('create')
            ->assertHasFormErrors(['shift_id']);

        $this->assertSame(5, $shift->refresh()->report->eggs_collected);
    }

    public function test_shift_status_follows_the_clock_until_a_report_is_filled(): void
    {
        $this->assertSame(ShiftStatus::Missed, $this->shift('2026-11-22', 'morning')->status());
        $this->assertSame(ShiftStatus::InProgress, $this->shift('2026-11-22', 'evening')->status());
        $this->assertSame(ShiftStatus::Upcoming, $this->shift('2026-11-23', 'morning')->status());
    }

    public function test_members_do_not_see_draft_months_but_admins_do(): void
    {
        ScheduleMonth::first()->update(['status' => ScheduleStatus::Draft]);
        $filters = ['upcoming' => ['isActive' => false]];

        $this->actingAs($this->member('Awan'));
        Livewire::test(ListShifts::class, ['tableFilters' => $filters])->assertCountTableRecords(0);

        $this->actingAs($this->member('Zul'));
        Livewire::test(ListShifts::class, ['tableFilters' => $filters])->assertCountTableRecords(60);
    }

    public function test_only_admins_can_reassign_a_shift(): void
    {
        $shift = $this->shift('2026-11-23', 'morning');
        $awan = $this->member('Awan');

        $this->actingAs($awan);
        $this->get(EditShift::getUrl(['record' => $shift]))->assertForbidden();

        $this->actingAs($this->member('Zul'));
        Livewire::test(EditShift::class, ['record' => $shift->getRouteKey()])
            ->fillForm(['assigned_user_id' => $awan->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($awan->id, $shift->refresh()->assigned_user_id);
    }

    public function test_the_seeded_november_schedule_is_exactly_the_original_csv(): void
    {
        $rows = array_map('str_getcsv', file(base_path('docs/data/schedule-2026-11.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        array_shift($rows);

        $this->assertCount(30, $rows);
        $this->assertSame(60, Shift::count());
        foreach ($rows as [$date, $morning, $evening]) {
            $this->assertSame($morning, $this->shift($date, 'morning')->assignedUser->name, "{$date} morning");
            $this->assertSame($evening, $this->shift($date, 'evening')->assignedUser->name, "{$date} evening");
        }
    }
}
