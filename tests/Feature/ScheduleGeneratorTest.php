<?php

namespace Tests\Feature;

use App\Enums\ScheduleStatus;
use App\Models\ScheduleMonth;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Services\ScheduleGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;
use Tests\TestCase;

class ScheduleGeneratorTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-25 06:00:00');
    }

    private function generate(string $month): ScheduleMonth
    {
        return app(ScheduleGenerator::class)->generate(Carbon::parse($month));
    }

    /** @return Collection<int, Shift> */
    private function shiftsOf(ScheduleMonth $schedule): Collection
    {
        return $schedule->shifts()->get();
    }

    private function assertFollowsTheRules(ScheduleMonth $schedule): void
    {
        $shifts = $this->shiftsOf($schedule);
        $days = $schedule->month->daysInMonth;
        $this->assertCount($days * 2, $shifts);

        // Both sessions filled on every day.
        $this->assertSame($days * 2, $shifts->map(fn (Shift $s) => $s->date->toDateString().$s->session->value)->unique()->count());

        // Each day's pair is unique within the month.
        $pairs = $shifts->groupBy(fn (Shift $s) => $s->date->toDateString())
            ->map(fn ($day) => $day->pluck('assigned_user_id')->sort()->join('-'));
        $this->assertSame($days, $pairs->unique()->count(), 'A Morning + Evening pair repeats');

        // At least 2 rest days between a member's shifts, including the month before.
        $all = Shift::whereDate('date', '<=', $schedule->month->copy()->endOfMonth())->get()->groupBy('assigned_user_id');
        foreach ($all as $userId => $userShifts) {
            $dates = $userShifts->pluck('date')->sort()->values();
            for ($i = 1; $i < $dates->count(); $i++) {
                $gap = (int) round($dates[$i - 1]->diffInDays($dates[$i]));
                $this->assertGreaterThanOrEqual(3, $gap, "User {$userId} has shifts on {$dates[$i - 1]->toDateString()} and {$dates[$i]->toDateString()}");
            }
        }

        // Morning and Evening each differ by at most one shift between members.
        foreach (['morning', 'evening'] as $session) {
            $counts = $shifts->where('session.value', $session)->countBy('assigned_user_id');
            $this->assertCount(User::onSchedule()->count(), $counts, "Someone has no {$session} shift");
            $this->assertLessThanOrEqual(1, $counts->max() - $counts->min(), "Uneven {$session} shifts");
        }
    }

    public function test_a_31_day_month_follows_the_november_rules_including_the_month_boundary(): void
    {
        // Run several times: the search is randomised.
        foreach (range(1, 5) as $_) {
            $december = $this->generate('2026-12-01');
            $this->assertSame(ScheduleStatus::Draft, $december->status);
            $this->assertFollowsTheRules($december);
        }

        // 62 shifts for 10 members: two members get 7, the rest 6.
        $totals = $this->shiftsOf($december)->countBy('assigned_user_id')->sort()->values()->all();
        $this->assertSame([6, 6, 6, 6, 6, 6, 6, 6, 7, 7], $totals);
    }

    public function test_extra_shifts_go_to_members_who_had_fewer_the_month_before(): void
    {
        $december = $this->shiftsOf($this->generate('2026-12-01'))->countBy('assigned_user_id');
        $january = $this->shiftsOf($this->generate('2027-01-01'))->countBy('assigned_user_id');

        $hadSevenInDecember = $december->filter(fn (int $n) => $n === 7)->keys();
        $this->assertCount(2, $hadSevenInDecember);
        foreach ($hadSevenInDecember as $userId) {
            $this->assertSame(6, $january[$userId]);
        }
    }

    public function test_a_28_day_month_spreads_the_shortfall_evenly(): void
    {
        $this->generate('2026-12-01');
        $this->generate('2027-01-01');
        $february = $this->generate('2027-02-01');

        $this->assertFollowsTheRules($february);
        $totals = $this->shiftsOf($february)->countBy('assigned_user_id')->sort()->values()->all();
        $this->assertSame([5, 5, 5, 5, 6, 6, 6, 6, 6, 6], $totals);
    }

    public function test_a_member_with_a_session_preference_only_gets_that_session_and_keeps_a_fair_total(): void
    {
        User::where('name', 'Awan')->update(['shift_preference' => 'evening']); // works mornings
        User::where('name', 'Achan')->update(['shift_preference' => 'morning']);
        $awan = User::where('name', 'Awan')->value('id');
        $achan = User::where('name', 'Achan')->value('id');

        foreach (range(1, 5) as $_) {
            $shifts = $this->shiftsOf($this->generate('2026-12-01'));

            $this->assertCount(62, $shifts);
            $this->assertSame(0, $shifts->where('assigned_user_id', $awan)->where('session.value', 'morning')->count());
            $this->assertSame(0, $shifts->where('assigned_user_id', $achan)->where('session.value', 'evening')->count());
            $totals = $shifts->countBy('assigned_user_id');
            $this->assertLessThanOrEqual(1, $totals->max() - $totals->min(), 'A preference changes the session, not how many shifts');

            foreach ($shifts->groupBy('assigned_user_id') as $userId => $own) {
                $dates = $own->pluck('date')->sort()->values();
                for ($i = 1; $i < $dates->count(); $i++) {
                    $this->assertGreaterThanOrEqual(3, $dates[$i - 1]->diffInDays($dates[$i]), "User {$userId} has shifts too close together");
                }
            }
        }
    }

    public function test_too_many_members_wanting_one_session_gives_a_clear_error(): void
    {
        // Six members with 6 or 7 shifts each need more than the 31 Morning shifts of December.
        User::onSchedule()->orderBy('id')->limit(6)->update(['shift_preference' => 'morning']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Too many members asked for Morning only');
        $this->generate('2026-12-01');
    }

    public function test_an_away_member_gets_no_shift_on_away_days_and_a_smaller_share(): void
    {
        $rizal = User::where('name', 'Rizal')->first();
        $rizal->update(['away_from' => '2026-12-10', 'away_until' => '2026-12-20']);

        foreach (range(1, 3) as $_) {
            $shifts = $this->shiftsOf($this->generate('2026-12-01'));
            $own = $shifts->where('assigned_user_id', $rizal->id);

            $this->assertCount(62, $shifts);
            $this->assertTrue($own->every(fn (Shift $s) => $s->date->lt('2026-12-10') || $s->date->gt('2026-12-20')), 'Rizal has a shift while away');
            // Here 20 of 31 days: 62 × 20 / 290 ≈ 4.3 shifts; everyone else 6 or 7.
            $this->assertSame(4, $own->count());
            $this->assertGreaterThanOrEqual(6, $shifts->where('assigned_user_id', '!=', $rizal->id)->countBy('assigned_user_id')->min());
        }
    }

    public function test_shift_times_come_from_settings(): void
    {
        Setting::put('shift.morning', ['start' => '05:30', 'end' => '08:30']);

        $shift = $this->generate('2026-12-01')->shifts()->where('session', 'morning')->first();

        $this->assertStringStartsWith('05:30', $shift->starts_at);
        $this->assertStringStartsWith('08:30', $shift->ends_at);
    }

    public function test_a_published_month_is_never_regenerated(): void
    {
        $before = Shift::orderBy('id')->pluck('assigned_user_id', 'id');

        $this->expectException(RuntimeException::class);
        try {
            $this->generate('2026-11-01');
        } finally {
            $this->assertEquals($before, Shift::orderBy('id')->pluck('assigned_user_id', 'id'));
        }
    }

    public function test_the_command_creates_next_month_once(): void
    {
        $this->artisan('shifts:generate')->assertSuccessful();
        $this->artisan('shifts:generate')->assertSuccessful();

        $december = ScheduleMonth::whereDate('month', '2026-12-01')->sole();
        $this->assertSame(ScheduleStatus::Draft, $december->status);
        $this->assertSame(62, $december->shifts()->count());
    }
}
