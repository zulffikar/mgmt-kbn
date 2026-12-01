<?php

namespace App\Models;

use App\Notifications\FeedRunningLow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One purchase of chicken feed. "Start using" and "Mark finished" give how many days it lasted, which
 * is used to estimate when the lot in use runs out. Kilograms, price, and cost are for admins only.
 */
#[Fillable(['purchased_on', 'quantity_kg', 'price', 'notes', 'started_on', 'finished_on', 'created_by_id', 'low_notified_at'])]
class FeedPurchase extends Model
{
    use LogsActivity;

    public const BOUGHT = 'bought';

    public const IN_USE = 'in_use';

    public const FINISHED = 'finished';

    public const DEFAULT_WARN_DAYS = 5;

    protected function casts(): array
    {
        return [
            'purchased_on' => 'date',
            'started_on' => 'date',
            'finished_on' => 'date',
            'quantity_kg' => 'float',
            'price' => 'integer',
            'low_notified_at' => 'datetime',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** The lot in use now. */
    public function scopeRunning(Builder $query): void
    {
        $query->whereNotNull('started_on')->whereNull('finished_on');
    }

    public function status(): string
    {
        return match (true) {
            $this->finished_on !== null => self::FINISHED,
            $this->started_on !== null => self::IN_USE,
            default => self::BOUGHT,
        };
    }

    /** Days from the first to the last day of use, both counted; a running lot counts up to today. */
    public function daysUsed(): ?int
    {
        if (! $this->started_on) {
            return null;
        }

        return (int) $this->started_on->diffInDays($this->finished_on ?? today()) + 1;
    }

    public function eggsCollected(): int
    {
        if (! $this->started_on) {
            return 0;
        }

        return (int) ShiftReport::whereHas('shift', fn (Builder $q) => $q->whereBetween('date', [
            $this->started_on->toDateString(),
            ($this->finished_on ?? today())->toDateString(),
        ]))->sum('eggs_collected');
    }

    /** Starts using this lot. Only one lot is in use at a time. */
    public function start(Carbon|string $on): void
    {
        $on = Carbon::parse($on)->startOfDay();

        match (true) {
            $this->started_on !== null => throw new RuntimeException('This lot is already in use or finished.'),
            static::running()->exists() => throw new RuntimeException('Another lot is still in use. Mark it finished first.'),
            $on->lt($this->purchased_on) => throw new RuntimeException('It cannot start before the purchase date.'),
            $on->gt(today()) => throw new RuntimeException('The start date cannot be in the future.'),
            default => $this->update(['started_on' => $on, 'low_notified_at' => null]),
        };
    }

    public function finish(Carbon|string $on): void
    {
        $on = Carbon::parse($on)->startOfDay();

        match (true) {
            $this->started_on === null || $this->finished_on !== null => throw new RuntimeException('Only a lot in use can be finished.'),
            $on->lt($this->started_on) => throw new RuntimeException('It cannot finish before it started.'),
            $on->gt(today()) => throw new RuntimeException('The finish date cannot be in the future.'),
            default => $this->update(['finished_on' => $on]),
        };
    }

    /**
     * Figures from the lots that are finished.
     *
     * @return array{lots: int, avgDays: ?float, kgPerDay: ?float, costPerDay: ?float, costPerEgg: ?float}
     */
    public static function summary(): array
    {
        $lots = static::whereNotNull('started_on')->whereNotNull('finished_on')->get();
        $days = $lots->sum(fn (self $lot) => $lot->daysUsed());
        $priced = $lots->whereNotNull('price');
        $pricedDays = $priced->sum(fn (self $lot) => $lot->daysUsed());
        $pricedEggs = $priced->sum(fn (self $lot) => $lot->eggsCollected());

        return [
            'lots' => $lots->count(),
            'avgDays' => $lots->isEmpty() ? null : $days / $lots->count(),
            'kgPerDay' => $days > 0 ? $lots->sum('quantity_kg') / $days : null,
            'costPerDay' => $pricedDays > 0 ? $priced->sum('price') / $pricedDays : null,
            'costPerEgg' => $pricedEggs > 0 ? $priced->sum('price') / $pricedEggs : null,
        ];
    }

    /**
     * When the lot in use will probably run out, from the kilograms the finished lots went through
     * per day. Null without a lot in use or without a finished lot to learn from.
     *
     * @return array{lot: self, endsOn: Carbon, daysLeft: int, expectedDays: int}|null
     */
    public static function forecast(): ?array
    {
        $lot = static::running()->first();
        $kgPerDay = static::summary()['kgPerDay'];

        if (! $lot || ! $kgPerDay) {
            return null;
        }

        $expectedDays = max(1, (int) round($lot->quantity_kg / $kgPerDay));
        $endsOn = $lot->started_on->copy()->addDays($expectedDays - 1);

        return ['lot' => $lot, 'endsOn' => $endsOn, 'daysLeft' => (int) today()->diffInDays($endsOn, false), 'expectedDays' => $expectedDays];
    }

    /**
     * Tells the admins once when the lot in use is expected to run out within the warning period
     * (setting feed.warn_days). Run daily by the scheduler.
     *
     * @return int number of admins told
     */
    public static function notifyIfLow(): int
    {
        $forecast = static::forecast();

        if (! $forecast || $forecast['lot']->low_notified_at || $forecast['daysLeft'] > static::warnDays()) {
            return 0;
        }

        $admins = User::role(config('filament-shield.super_admin.name'))->where('is_active', true)->get();
        Notification::send($admins, new FeedRunningLow($forecast['lot'], $forecast['endsOn'], $forecast['daysLeft']));
        $forecast['lot']->newQuery()->whereKey($forecast['lot']->id)->update(['low_notified_at' => now()]);

        return $admins->count();
    }

    public static function warnDays(): int
    {
        return (int) Setting::get('feed.warn_days', self::DEFAULT_WARN_DAYS);
    }

    public static function rupiah(int|float $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogIfAttributesChangedOnly(['low_notified_at']);
    }
}
