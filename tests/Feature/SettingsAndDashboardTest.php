<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\ShiftReports\Pages\CreateShiftReport;
use App\Filament\Resources\Tasks\Pages\CreateTask;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Filament\Resources\Tasks\TaskResource;
use App\Filament\Widgets\MyNextShifts;
use App\Filament\Widgets\TodayShifts;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Task;
use App\Models\User;
use App\Services\ScheduleGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsAndDashboardTest extends TestCase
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

    public function test_saved_settings_drive_new_schedules_and_reminders(): void
    {
        $this->actingAs($this->user('Zul'));

        Livewire::test(ManageSettings::class)
            ->assertSet('data.morning_start', '05:00')
            ->fillForm([
                'morning_start' => '05:30', 'morning_end' => '08:30', 'morning_reminder' => '20:00',
                'evening_start' => '16:00', 'evening_end' => '18:00', 'evening_reminder' => '10:00',
                'generate_day' => 20,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $december = app(ScheduleGenerator::class)->generate(Carbon::parse('2026-12-01'));
        $morning = $december->shifts()->where('session', 'morning')->first();
        $this->assertStringStartsWith('05:30', $morning->starts_at);
        $this->assertStringStartsWith('08:30', $morning->ends_at);

        $this->assertSame($morning->date->copy()->subDay()->format('Y-m-d').' 20:00', $morning->remindAt()->format('Y-m-d H:i'));
        $this->assertSame(20, Setting::get('schedule.generate_day'));
        $this->assertStringStartsWith('05:00', Shift::whereDate('date', '2026-11-23')->where('session', 'morning')->first()->starts_at, 'Existing shifts keep their times');
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAs($this->user('Zul'));

        Livewire::test(ManageSettings::class)
            ->fillForm(['morning_start' => '08:00', 'morning_end' => '07:00', 'generate_day' => 31])
            ->call('save')
            ->assertHasFormErrors(['morning_end', 'generate_day']);
    }

    public function test_only_admins_reach_settings_and_tasks(): void
    {
        $this->actingAs($this->user('Awan'));

        $this->get(ManageSettings::getUrl())->assertForbidden();
        $this->get(TaskResource::getUrl('index'))->assertForbidden();
        $this->get(TaskResource::getUrl('create'))->assertForbidden();
    }

    public function test_a_deactivated_task_leaves_new_reports_but_new_tasks_appear(): void
    {
        $this->actingAs($this->user('Zul'));
        Task::where('name', 'Menyiram Tanaman')->update(['is_active' => false]);
        Livewire::test(CreateTask::class)->fillForm(['name' => 'Bersihkan kandang', 'is_active' => true])->call('create')->assertHasNoFormErrors();
        Livewire::test(ListTasks::class)->assertCanSeeTableRecords(Task::all());

        $names = Task::active()->pluck('name')->all();
        $this->assertSame(['Memberi Makan dan Minum Ayam', 'Cuci Tempat Pakan dan Minum Ayam', 'Bersihkan kandang'], $names);

        $options = Livewire::test(CreateShiftReport::class)->instance()->form->getFlatFields()['tasks']->getOptions();
        $this->assertSame(['Memberi Makan dan Minum Ayam', 'Cuci Tempat Pakan dan Minum Ayam (optional)', 'Bersihkan kandang (optional)'], array_values($options));
    }

    public function test_the_dashboard_lists_todays_shifts_and_my_next_shifts(): void
    {
        $this->actingAs($this->user('Gomet')); // Truong 22 Nov morning, Gomet evening

        Livewire::test(TodayShifts::class)
            ->assertCanSeeTableRecords(Shift::whereDate('date', '2026-11-22')->get())
            ->assertCountTableRecords(2);

        $mine = Livewire::test(MyNextShifts::class);
        $expected = Shift::where('assigned_user_id', $this->user('Gomet')->id)->whereDate('date', '>=', '2026-11-22')->chronological()->take(5)->get();
        $mine->assertCanSeeTableRecords($expected, inOrder: true)->assertCountTableRecords(3); // 22 Nov evening, 26 Nov morning, 29 Nov evening
        $this->assertSame('2026-11-22', $expected->first()->date->toDateString(), 'The shift in progress is listed until its report is filled');
    }
}
