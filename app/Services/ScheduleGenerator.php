<?php

namespace App\Services;

use App\Enums\ScheduleStatus;
use App\Enums\ShiftSession;
use App\Models\ScheduleMonth;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;
use RuntimeException;

/**
 * Builds a month's schedule with the rules of the November 2026 "Jadwal Piket KPK":
 * - Morning and Evening shifts are spread as evenly as possible per member; in months
 *   that do not divide evenly, the extra shifts go to members who had fewer last month.
 * - At least 2 rest days between a member's shifts, also across the month boundary.
 * - Each day's Morning + Evening pair is unique within the month.
 */
class ScheduleGenerator
{
    /** Shifts on day 1 and day 4 leave 2 rest days in between. */
    public const MIN_GAP_DAYS = 3;

    private const SESSIONS = ['morning', 'evening'];

    private const MAX_ATTEMPTS = 50;

    private const MAX_STEPS_PER_ATTEMPT = 20000;

    private Randomizer $random;

    private int $days;

    private int $steps;

    /** @var array<string, array<int, int>> session => user id => shifts still to assign */
    private array $quota;

    /** @var array<int, int> user id => day of the member's latest shift */
    private array $lastDay;

    /** @var array<string, true> */
    private array $pairs;

    /** @var array<int, array{int, string, int}> [day, session, user id] */
    private array $assigned;

    public function __construct(?Randomizer $random = null)
    {
        $this->random = $random ?? new Randomizer;
    }

    /**
     * Creates the month as a draft, or replaces the shifts of an existing draft.
     */
    public function generate(Carbon $month): ScheduleMonth
    {
        $month = $month->copy()->startOfMonth();
        $existing = ScheduleMonth::whereDate('month', $month)->first();

        if ($existing?->status === ScheduleStatus::Published) {
            throw new RuntimeException($month->format('F Y').' is already published. Unpublish it first to regenerate.');
        }

        $members = User::where('is_active', true)->orderBy('id')->pluck('id')->all();
        $plan = $this->plan($month, $members);
        $times = collect(ShiftSession::cases())->mapWithKeys(fn (ShiftSession $session) => [
            $session->value => Setting::get("shift.{$session->value}", array_combine(['start', 'end'], $session->defaultTimes())),
        ]);

        return DB::transaction(function () use ($existing, $month, $plan, $times) {
            $schedule = $existing ?? ScheduleMonth::create(['month' => $month, 'status' => ScheduleStatus::Draft]);
            $schedule->shifts()->delete();

            foreach ($plan as [$day, $session, $userId]) {
                $schedule->shifts()->create([
                    'date' => $month->copy()->day($day)->toDateString(),
                    'session' => $session,
                    'starts_at' => $times[$session]['start'],
                    'ends_at' => $times[$session]['end'],
                    'assigned_user_id' => $userId,
                ]);
            }

            return $schedule;
        });
    }

    /**
     * @param  array<int>  $members  active user ids
     * @return array<int, array{int, string, int}> [day, session, user id], in date order
     */
    public function plan(Carbon $month, array $members): array
    {
        if (count($members) < 2) {
            throw new RuntimeException('At least 2 active members are needed to generate a schedule.');
        }

        $month = $month->copy()->startOfMonth();
        $this->days = $month->daysInMonth;
        $quota = $this->quotas($month, $members);
        $lastDay = $this->lastShiftDays($month, $members);

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $this->quota = $quota;
            $this->lastDay = $lastDay;
            $this->pairs = [];
            $this->assigned = [];
            $this->steps = 0;

            if ($this->fill(0)) {
                return $this->assigned;
            }
        }

        throw new RuntimeException('Could not find a schedule that meets the rules for '.$month->format('F Y').'.');
    }

    /**
     * Per-member Morning and Evening counts. Members with fewer shifts last month come
     * first and get the extra Morning shifts; the extra Evening shifts go to the next
     * members in that order, so nobody gets two extras before everyone has one.
     *
     * @return array<string, array<int, int>>
     */
    private function quotas(Carbon $month, array $members): array
    {
        $previous = Shift::whereIn('assigned_user_id', $members)
            ->whereDate('date', '>=', $month->copy()->subMonth())
            ->whereDate('date', '<', $month)
            ->selectRaw('assigned_user_id, count(*) as total')
            ->groupBy('assigned_user_id')
            ->pluck('total', 'assigned_user_id');

        $order = $this->random->shuffleArray($members);
        usort($order, fn (int $a, int $b) => ($previous[$a] ?? 0) <=> ($previous[$b] ?? 0));

        $count = count($order);
        $base = intdiv($this->days, $count);
        $extra = $this->days % $count;
        $quota = [];

        foreach ($order as $i => $id) {
            $quota['morning'][$id] = $base + ($i < $extra ? 1 : 0);
            $quota['evening'][$id] = $base + ((($i - $extra) % $count + $count) % $count < $extra ? 1 : 0);
        }

        return $quota;
    }

    /**
     * Day number of each member's latest shift before this month, relative to it
     * (the last day of the previous month is 0).
     *
     * @return array<int, int>
     */
    private function lastShiftDays(Carbon $month, array $members): array
    {
        $latest = Shift::whereIn('assigned_user_id', $members)
            ->whereDate('date', '>=', $month->copy()->subDays(self::MIN_GAP_DAYS))
            ->whereDate('date', '<', $month)
            ->selectRaw('assigned_user_id, max(date) as latest')
            ->groupBy('assigned_user_id')
            ->pluck('latest', 'assigned_user_id');

        return collect($members)->mapWithKeys(fn (int $id) => [
            $id => isset($latest[$id])
                ? 1 - (int) round(Carbon::parse($latest[$id])->startOfDay()->diffInDays($month))
                : -self::MIN_GAP_DAYS,
        ])->all();
    }

    /** Depth-first search over the slots: day 1 morning, day 1 evening, day 2 morning, … */
    private function fill(int $slot): bool
    {
        if ($slot === $this->days * 2) {
            return true;
        }

        if (++$this->steps > self::MAX_STEPS_PER_ATTEMPT) {
            return false;
        }

        $day = intdiv($slot, 2) + 1;
        $session = self::SESSIONS[$slot % 2];
        $morning = $session === 'evening' ? $this->assigned[$slot - 1][2] : null;

        foreach ($this->candidates($day, $session, $morning) as $id) {
            $previousDay = $this->lastDay[$id];
            $this->quota[$session][$id]--;
            $this->lastDay[$id] = $day;
            $this->assigned[$slot] = [$day, $session, $id];
            $pair = $morning !== null ? $this->pairKey($morning, $id) : null;
            if ($pair) {
                $this->pairs[$pair] = true;
            }

            if ($this->stillFeasible($day, $session) && $this->fill($slot + 1)) {
                return true;
            }

            $this->quota[$session][$id]++;
            $this->lastDay[$id] = $previousDay;
            unset($this->assigned[$slot]);
            if ($pair) {
                unset($this->pairs[$pair]);
            }
        }

        return false;
    }

    /**
     * Members who may take this slot, most constrained first (most shifts left to place),
     * random among equals.
     *
     * @return array<int>
     */
    private function candidates(int $day, string $session, ?int $morning): array
    {
        $ids = array_filter(
            array_keys($this->quota[$session]),
            fn (int $id) => $this->quota[$session][$id] > 0
                && $day - $this->lastDay[$id] >= self::MIN_GAP_DAYS
                && ($morning === null || ! isset($this->pairs[$this->pairKey($morning, $id)])),
        );

        $ids = $this->random->shuffleArray(array_values($ids));
        usort($ids, fn (int $a, int $b) => $this->remaining($b) <=> $this->remaining($a));

        return $ids;
    }

    /** Prunes branches where some member can no longer fit their remaining shifts. */
    private function stillFeasible(int $day, string $session): bool
    {
        $nextFree = $session === 'morning' ? $day : $day + 1;

        foreach ($this->lastDay as $id => $last) {
            $earliest = max($nextFree, $last + self::MIN_GAP_DAYS);
            $capacity = $earliest > $this->days ? 0 : intdiv($this->days - $earliest, self::MIN_GAP_DAYS) + 1;

            if ($this->remaining($id) > $capacity) {
                return false;
            }
        }

        return true;
    }

    private function remaining(int $id): int
    {
        return $this->quota['morning'][$id] + $this->quota['evening'][$id];
    }

    private function pairKey(int $a, int $b): string
    {
        return min($a, $b).'-'.max($a, $b);
    }
}
