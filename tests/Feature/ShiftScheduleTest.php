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
        $this->assertCount(3, $report->tasks);
        $this->assertSame(ShiftStatus::Covered, $shift->status());
    }

    public function test_only_feeding_is_required_and_it_is_listed_first(): void
    {
        $gomet = $this->member('Gomet');
        $shift = $this->shift('2026-11-22', 'evening');
        $this->actingAs($gomet);
        $feeding = Task::where('name', 'Memberi Makan dan Minum Ayam')->value('id');

        $form = Livewire::test(CreateShiftReport::class);
        $this->assertSame('Memberi Makan dan Minum Ayam', array_values($form->instance()->form->getFlatFields()['tasks']->getOptions())[0]);

        // Raining: watering and washing left out, but the chickens were fed.
        $form->fillForm(['shift_id' => $shift->id, 'tasks' => [], 'eggs_collected' => 9])
            ->call('create')
            ->assertHasFormErrors(['tasks']);
        $this->assertNull($shift->refresh()->report);

        $form->fillForm(['shift_id' => $shift->id, 'tasks' => [$feeding], 'eggs_collected' => 9])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame(['Memberi Makan dan Minum Ayam'], $shift->refresh()->report->tasks->pluck('name')->all());
    }

    public function test_the_report_form_opens_on_my_latest_started_shift_without_a_report(): void
    {
        // Gomet has the 22 Nov evening shift, which is in progress now.
        $gomet = $this->member('Gomet');
        $this->actingAs($gomet);

        Livewire::test(CreateShiftReport::class)
            ->assertFormSet(['shift_id' => $this->shift('2026-11-22', 'evening')->id, 'performed_by_id' => $gomet->id]);

        // With a link (dashboard or pop-up) the linked shift wins.
        $other = $this->shift('2026-11-22', 'morning');
        Livewire::withQueryParams(['shift' => $other->id])->test(CreateShiftReport::class)
            ->assertFormSet(['shift_id' => $other->id]);
    }

    public function test_the_report_form_has_no_default_shift_when_none_of_mine_is_waiting(): void
    {
        $this->actingAs($this->member('Muflih')); // the admin who is not on the duty schedule has no shifts

        Livewire::test(CreateShiftReport::class)->assertFormSet(['shift_id' => null]);
    }

    public function test_members_open_the_schedule_on_their_own_shifts_and_admins_see_everyone(): void
    {
        $gomet = $this->member('Gomet');
        $this->actingAs($gomet);
        $mine = Shift::where('assigned_user_id', $gomet->id)->whereDate('date', '>=', '2026-11-22')->get();
        $others = Shift::where('assigned_user_id', '!=', $gomet->id)->whereDate('date', '>=', '2026-11-22')->get();

        Livewire::test(ListShifts::class)
            ->assertCanSeeTableRecords($mine)
            ->assertCanNotSeeTableRecords($others);

        $this->actingAs($this->member('Zul'));
        Livewire::test(ListShifts::class)->assertCanSeeTableRecords($others->take(3));
    }

    public function test_the_schedule_opens_on_the_month_of_my_next_shift(): void
    {
        // Gomet has no shifts left in November, only one in a published December.
        $gomet = $this->member('Gomet');
        Shift::where('assigned_user_id', $gomet->id)->whereDate('date', '>=', '2026-11-22')
            ->update(['assigned_user_id' => $this->member('Zul')->id]);
        $december = ScheduleMonth::create(['month' => '2026-12-01', 'status' => ScheduleStatus::Published]);
        $december->shifts()->create(['date' => '2026-12-03', 'session' => 'morning', 'starts_at' => '05:00', 'ends_at' => '08:00', 'assigned_user_id' => $gomet->id]);

        $this->actingAs($gomet);
        Livewire::test(ListShifts::class)
            ->assertSet('tableFilters.schedule_month_id.value', $december->id)
            ->assertCountTableRecords(1);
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
