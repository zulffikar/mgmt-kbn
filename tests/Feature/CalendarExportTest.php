<?php

namespace Tests\Feature;

use App\Enums\ScheduleStatus;
use App\Filament\Resources\Shifts\Pages\ListShifts;
use App\Models\ScheduleMonth;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CalendarExportTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function member(string $name): User
    {
        return User::where('name', $name)->firstOrFail();
    }

    private function november(): ScheduleMonth
    {
        return ScheduleMonth::whereDate('month', '2026-11-01')->firstOrFail();
    }

    private function download(User $user, ScheduleMonth $month)
    {
        return $this->actingAs($user)->get(route('calendar.month', $month));
    }

    public function test_a_member_downloads_only_their_own_shifts_of_the_month(): void
    {
        $awan = $this->member('Awan');
        $mine = Shift::where('schedule_month_id', $this->november()->id)->where('assigned_user_id', $awan->id)->chronological()->get();
        $others = Shift::where('schedule_month_id', $this->november()->id)->where('assigned_user_id', '!=', $awan->id)->first();

        $response = $this->download($awan, $this->november());

        $response->assertOk();
        $this->assertStringStartsWith('text/calendar', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('jadwal-kebun-2026-11.ics', $response->headers->get('Content-Disposition'));
        $body = $response->getContent();
        $this->assertSame($mine->count(), substr_count($body, 'BEGIN:VEVENT'));
        $this->assertSame($mine->count(), substr_count($body, 'END:VEVENT'));
        foreach ($mine as $shift) {
            $this->assertStringContainsString("UID:shift-{$shift->id}@kebunkomunal", $body);
        }
        $this->assertStringNotContainsString("UID:shift-{$others->id}@", $body);
    }

    public function test_times_are_correct_in_utc_for_jakarta_and_the_text_is_indonesian(): void
    {
        $morning = Shift::where('schedule_month_id', $this->november()->id)->where('session', 'morning')->orderBy('date')->firstOrFail();
        $body = $this->download($morning->assignedUser, $this->november())->getContent();

        // 05.00-08.00 WIB is 22:00 the day before to 01:00 UTC.
        $start = $morning->date->copy()->subDay()->format('Ymd').'T220000Z';
        $end = $morning->date->format('Ymd').'T010000Z';
        $this->assertStringContainsString("DTSTART:{$start}", $body);
        $this->assertStringContainsString("DTEND:{$end}", $body);
        $this->assertStringContainsString('SUMMARY:Kebun Komunal: Pagi', $body);
        $this->assertStringContainsString('TRIGGER:-PT1H', $body);
    }

    public function test_the_file_is_valid_ics_text_with_crlf_and_lines_of_at_most_75_bytes(): void
    {
        $body = $this->download($this->member('Awan'), $this->november())->getContent();

        $this->assertStringContainsString("\r\n", $body);
        $this->assertStringNotContainsString("\n\n", str_replace("\r\n", "\n", $body).'x');
        foreach (explode("\r\n", rtrim($body)) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line), $line);
        }
        // The description holds a comma-free escaped newline, not a raw one.
        $this->assertStringContainsString('\n', $body);
    }

    public function test_a_draft_month_and_a_member_without_shifts_get_nothing(): void
    {
        $awan = $this->member('Awan');
        $this->november()->update(['status' => ScheduleStatus::Draft]);
        $this->download($awan, $this->november())->assertNotFound();

        $this->november()->update(['status' => ScheduleStatus::Published]);
        $this->download($this->member('Muflih'), $this->november())->assertNotFound();
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->get(route('calendar.month', $this->november()))->assertRedirect('/admin/login');
    }

    public function test_the_button_shows_on_the_schedule_for_a_member_with_shifts_but_not_for_an_admin_without(): void
    {
        $this->travelTo('2026-11-10 09:00:00');

        $this->actingAs($this->member('Awan'));
        Livewire::test(ListShifts::class)->assertActionVisible('calendar');

        $this->actingAs($this->member('Muflih'));
        Livewire::test(ListShifts::class)->assertActionHidden('calendar');
    }

    public function test_the_button_follows_the_month_chosen_in_the_filter(): void
    {
        $this->travelTo('2026-11-10 09:00:00');
        $awan = $this->member('Awan');
        $december = ScheduleMonth::create(['month' => '2026-12-01', 'status' => ScheduleStatus::Published]);
        Shift::create(['schedule_month_id' => $december->id, 'date' => '2026-12-02', 'session' => 'morning', 'starts_at' => '05:00', 'ends_at' => '08:00', 'assigned_user_id' => $awan->id]);

        $this->actingAs($awan);
        Livewire::test(ListShifts::class)
            ->filterTable('schedule_month_id', $this->november()->id)
            ->assertActionHasUrl('calendar', route('calendar.month', $this->november()))
            ->filterTable('schedule_month_id', $december->id)
            ->assertActionHasUrl('calendar', route('calendar.month', $december));
    }
}
