<?php

namespace Tests\Feature;

use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\EggDistributions\Pages\ListEggDistributions;
use App\Filament\Resources\ShiftReports\Pages\ListShiftReports;
use App\Filament\Resources\Shifts\Pages\ListShifts;
use App\Models\EggDistribution;
use App\Models\Shift;
use App\Models\ShiftReport;
use App\Models\User;
use Filament\Actions\Exports\Models\Export;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ExportAndActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-22 17:00:00');
        Storage::fake('local');
    }

    private function user(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    private function shift(string $date, string $session): Shift
    {
        return Shift::whereDate('date', $date)->where('session', $session)->firstOrFail();
    }

    /** @return array<int, array<string, string>> rows of the last export, keyed by header */
    private function lastExportRows(): array
    {
        $export = Export::latest('id')->firstOrFail();
        $disk = Storage::disk('local');
        $dir = "filament_exports/{$export->getKey()}";
        $lines = array_map('str_getcsv', file_get_contents($disk->path("{$dir}/headers.csv")) === '' ? [] : [trim($disk->get("{$dir}/headers.csv"))]);
        $headers = array_map(fn (string $h) => ltrim($h, "\u{FEFF}"), $lines[0]);

        return collect($disk->files($dir))
            ->filter(fn (string $f) => preg_match('/\d{16}\.csv$/', $f))
            ->flatMap(fn (string $f) => array_filter(explode("\n", trim($disk->get($f)))))
            ->map(fn (string $line) => array_combine($headers, str_getcsv($line)))
            ->values()
            ->all();
    }

    private function reportFor(Shift $shift, User $by, int $eggs, ?string $notes = null): ShiftReport
    {
        return $shift->report()->create(['performed_by_id' => $by->id, 'reported_by_id' => $by->id, 'eggs_collected' => $eggs, 'notes' => $notes]);
    }

    public function test_the_report_export_follows_the_date_filter_and_marks_covered_shifts(): void
    {
        $gomet = $this->user('Gomet');
        $this->reportFor($this->shift('2026-11-22', 'evening'), $this->user('Awan'), 14, 'Ayam lemas'); // covered
        $this->reportFor($this->shift('2026-11-10', 'morning'), $this->user('Zul'), 9);               // out of range

        $this->actingAs($this->user('Zul'));
        Livewire::test(ListShiftReports::class)
            ->filterTable('date', ['from' => '2026-11-20', 'until' => '2026-11-22'])
            ->callAction(TestAction::make('export')->table())
            ->assertNotified();

        $rows = $this->lastExportRows();
        $this->assertCount(1, $rows);
        $this->assertSame('2026-11-22', $rows[0]['Date']);
        $this->assertSame('Evening', $rows[0]['Session']);
        $this->assertSame($gomet->name, $rows[0]['Assigned member']);
        $this->assertSame('Awan', $rows[0]['Done by']);
        $this->assertSame('Yes', $rows[0]['Covered']);
        $this->assertSame('', $rows[0]['Tasks done']);
        $this->assertSame('Ayam lemas', $rows[0]['Notes']);
        $this->assertSame('14', $rows[0]['Eggs collected']);
    }

    public function test_the_attendance_export_lists_status_and_who_did_each_shift(): void
    {
        $this->reportFor($this->shift('2026-11-22', 'evening'), $this->user('Awan'), 14);

        $this->actingAs($this->user('Zul'));
        Livewire::test(ListShifts::class)
            ->filterTable('upcoming', ['isActive' => false])
            ->filterTable('assigned_user_id', $this->user('Gomet')->id)
            ->callAction(TestAction::make('export')->table());

        $rows = collect($this->lastExportRows());
        $this->assertSame(6, $rows->count()); // Gomet has 3 morning + 3 evening in November
        $evening = $rows->firstWhere('Date', '2026-11-22');
        $this->assertSame('Covered', $evening['Status']);
        $this->assertSame('Awan', $evening['Done by']);
        $this->assertSame('Missed', $rows->firstWhere('Date', '2026-11-08')['Status']);
    }

    public function test_the_egg_export_has_one_row_per_round_with_a_column_per_member(): void
    {
        $zul = $this->user('Zul');
        $this->reportFor($this->shift('2026-11-02', 'morning'), $zul, 20);
        foreach (['2026-11-05' => [3, 1], '2026-11-20' => [4, 2]] as $date => [$awan, $dito]) {
            $d = EggDistribution::create(['distributed_on' => $date, 'created_by_id' => $zul->id, 'notes' => "round {$date}"]);
            $d->items()->createMany([
                ['user_id' => $this->user('Awan')->id, 'quantity' => $awan],
                ['user_id' => $this->user('Dito')->id, 'quantity' => $dito],
            ]);
        }

        $this->actingAs($zul);
        Livewire::test(ListEggDistributions::class)
            ->filterTable('date', ['from' => '2026-11-15', 'until' => '2026-11-30'])
            ->callAction(TestAction::make('export')->table());

        $rows = $this->lastExportRows();
        $this->assertCount(1, $rows);
        $this->assertSame('2026-11-20', $rows[0]['Date']);
        $this->assertSame('6', $rows[0]['Total']);
        $this->assertSame('4', $rows[0]['Awan']);
        $this->assertSame('2', $rows[0]['Dito']);
        $this->assertSame('0', $rows[0]['Gomet']);
    }

    public function test_members_cannot_see_the_export_buttons_or_the_activity_log(): void
    {
        $this->actingAs($this->user('Awan'));

        Livewire::test(ListShiftReports::class)->assertActionHidden(TestAction::make('export')->table());
        Livewire::test(ListEggDistributions::class)->assertActionHidden(TestAction::make('export')->table());
        $this->get(ActivityLogResource::getUrl('index'))->assertForbidden();
    }

    public function test_the_activity_log_shows_who_changed_what_to_admins(): void
    {
        $awan = $this->user('Awan');
        $this->actingAs($awan);
        $report = $this->reportFor($this->shift('2026-11-22', 'evening'), $awan, 5);
        $report->update(['eggs_collected' => 8]);

        $update = Activity::where('subject_type', ShiftReport::class)->where('event', 'updated')->latest('id')->firstOrFail();
        $this->assertSame('Updated ShiftReport #'.$report->id, ActivityLogResource::what($update));
        $this->assertSame(['eggs_collected: 5 → 8'], ActivityLogResource::changes($update));

        $this->actingAs($this->user('Zul'));
        Livewire::test(ListActivityLogs::class)->assertCanSeeTableRecords([$update]);
    }
}
