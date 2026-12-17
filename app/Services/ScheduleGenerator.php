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
 * - A member who prefers one session only gets that session; the others fill the rest evenly.
 * - Days in a member's Away period get no shift for them, and their share shrinks with the days they are here.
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

    /** @var array<int, array<int, true>> user id => days of the month the member is away */
    private array $away = [];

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

        $users = User::onSchedule()->orderBy('id')->get();
        $plan = $this->plan(
            $month,
            $users->pluck('id')->all(),
            $users->mapWithKeys(fn (User $user) => [$user->id => $user->shift_preference->value])->all(),
            $users->mapWithKeys(fn (User $user) => [$user->id => $this->awayDays($user, $month)])->all(),
        );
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
     * @param  array<int, string>  $preferences  user id => any, morning, or evening (missing: any)
     * @param  array<int, array<int>>  $awayDays  user id => days of the month the member is away
     * @return array<int, array{int, string, int}> [day, session, user id], in date order
     */
    public function plan(Carbon $month, array $members, array $preferences = [], array $awayDays = []): array
    {
        if (count($members) < 2) {
            throw new RuntimeException('At least 2 active members are needed to generate a schedule.');
        }

        $month = $month->copy()->startOfMonth();
        $this->days = $month->daysInMonth;
        $this->away = array_map(fn (array $days) => array_fill_keys($days, true), $awayDays);
        $quota = $this->quotas($month, $members, $preferences);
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
     * Per-member Morning and Evening counts. Every member gets a share of the month's shifts in
     * proportion to the days they are here (equal when nobody is away); the extra shifts of a month
     * that does not divide evenly go to members who had fewer last month. Then each member's share is
     * split into Morning and Evening: members with a preference get only that session, the others
     * split the remaining Morning and Evening shifts as evenly as possible.
     *
     * @return array<string, array<int, int>>
     */
    private function quotas(Carbon $month, array $members, array $preferences): array
    {
        $previous = Shift::whereIn('assigned_user_id', $members)
            ->whereDate('date', '>=', $month->copy()->subMonth())
            ->whereDate('date', '<', $month)
            ->selectRaw('assigned_user_id, count(*) as total')
            ->groupBy('assigned_user_id')
            ->pluck('total', 'assigned_user_id');

        $order = $this->random->shuffleArray($members);
        usort($order, fn (int $a, int $b) => ($previous[$a] ?? 0) <=> ($previous[$b] ?? 0));

        $present = array_combine($order, array_map(fn (int $id) => $this->days - count($this->away[$id] ?? []), $order));
        $totals = self::apportion($this->days * 2, $present);

        $quota = ['morning' => array_fill_keys($order, 0), 'evening' => array_fill_keys($order, 0)];
        $flexible = [];

        foreach ($order as $id) {
            $preference = $preferences[$id] ?? 'any';
            if ($preference === 'any') {
                $flexible[$id] = $totals[$id];
            } else {
                $quota[$preference][$id] = $totals[$id];
            }
        }

        $morningLeft = $this->days - array_sum($quota['morning']);
        $eveningLeft = $this->days - array_sum($quota['evening']);

        if ($morningLeft < 0 || $eveningLeft < 0) {
            $session = $morningLeft < 0 ? 'Morning' : 'Evening';
            throw new RuntimeException("Too many members asked for {$session} only for ".$month->format('F Y').'. Ask one of them to allow both sessions, then generate again.');
        }

        foreach (self::apportion($morningLeft, $flexible) as $id => $morning) {
            $quota['morning'][$id] = $morning;
            $quota['evening'][$id] = $flexible[$id] - $morning;
        }

        return $quota;
    }

    /**
     * Splits $total over the keys of $weights in proportion to the weights (largest remainder).
     * Ties go to the earlier key, so the order of $weights decides who gets the extra ones.
     *
     * @param  array<int, int>  $weights
     * @return array<int, int>
     */
    private static function apportion(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        if ($sum === 0) {
            return array_map(fn () => 0, $weights);
        }

        $shares = [];
        $remainders = [];
        foreach ($weights as $id => $weight) {
            $shares[$id] = intdiv($total * $weight, $sum);
            $remainders[$id] = ($total * $weight) % $sum;
        }

        $rank = array_keys($weights);
        usort($rank, fn (int $a, int $b) => $remainders[$b] <=> $remainders[$a]
            ?: array_search($a, array_keys($weights)) <=> array_search($b, array_keys($weights)));

        foreach (array_slice($rank, 0, $total - array_sum($shares)) as $id) {
            $shares[$id]++;
        }

        return $shares;
    }

    /** @return array<int> days of $month (1-31) that $user is away */
    private function awayDays(User $user, Carbon $month): array
    {
        return collect(range(1, $month->daysInMonth))
            ->filter(fn (int $day) => $user->isAwayOn($month->copy()->day($day)))
            ->values()
            ->all();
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
                && ! isset($this->away[$id][$day])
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
