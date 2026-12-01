<?php

namespace App\Models;

use App\Enums\ScheduleStatus;
use App\Enums\ShiftSession;
use App\Enums\ShiftStatus;
use App\Notifications\ShiftReminder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['schedule_month_id', 'date', 'session', 'starts_at', 'ends_at', 'assigned_user_id'])]
class Shift extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'session' => ShiftSession::class,
            'reminded_at' => 'datetime',
            'manual_reminded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A reassigned (or swapped) shift needs a fresh reminder for its new member.
        static::saving(function (Shift $shift) {
            if ($shift->exists && $shift->isDirty('assigned_user_id')) {
                $shift->reminded_at = null;
            }
        });
    }

    public function scheduleMonth(): BelongsTo
    {
        return $this->belongsTo(ScheduleMonth::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function report(): HasOne
    {
        return $this->hasOne(ShiftReport::class);
    }

    public function startsAt(): Carbon
    {
        return $this->date->copy()->setTimeFromTimeString($this->starts_at);
    }

    public function endsAt(): Carbon
    {
        return $this->date->copy()->setTimeFromTimeString($this->ends_at);
    }

    /**
     * When to remind the assigned member: the evening before a Morning shift,
     * the same day for an Evening shift (times from settings).
     */
    public function remindAt(): Carbon
    {
        $time = Setting::get("reminder.{$this->session->value}", $this->session->defaultReminderTime());
        $day = $this->session === ShiftSession::Morning ? $this->date->copy()->subDay() : $this->date->copy();

        return $day->setTimeFromTimeString($time);
    }

    /** Minutes that must pass before the same shift can be reminded again by hand. */
    public const REMINDER_COOLDOWN_MINUTES = 60;

    /** A shift nobody has reported yet, that has not ended, today or tomorrow, in a published month. */
    public function canBeReminded(): bool
    {
        return ! $this->report
            && now()->lt($this->endsAt())
            && $this->date->lte(today()->addDay())
            && $this->scheduleMonth?->status === ScheduleStatus::Published;
    }

    /** When the shift can be reminded again, or null when it can be reminded now. */
    public function remindableAgainAt(): ?Carbon
    {
        $next = $this->manual_reminded_at?->copy()->addMinutes(self::REMINDER_COOLDOWN_MINUTES);

        return $next && $next->isFuture() ? $next : null;
    }

    /**
     * Sends the assigned member a reminder on behalf of $by. Returns false when the shift was already
     * reminded within the last hour. The claim is one conditional update, so two people pressing the
     * button at the same moment send one reminder.
     */
    public function remind(User $by): bool
    {
        $claimed = static::query()
            ->whereKey($this->id)
            ->where(fn (Builder $q) => $q->whereNull('manual_reminded_at')
                ->orWhere('manual_reminded_at', '<=', now()->subMinutes(self::REMINDER_COOLDOWN_MINUTES)))
            ->update(['manual_reminded_at' => now()]);

        if ($claimed === 0) {
            return false;
        }

        $this->refresh();
        $this->assignedUser->notify(new ShiftReminder($this, $by));
        activity()->causedBy($by)->performedOn($this)->log('reminded');

        return true;
    }

    public function hasStarted(): bool
    {
        return now()->gte($this->startsAt());
    }

    /** Shifts of published months that have not started yet. */
    public function scopeOpenForChanges(Builder $query): void
    {
        $query->whereDate('date', '>=', today())
            ->whereHas('scheduleMonth', fn (Builder $q) => $q->where('status', ScheduleStatus::Published));
    }

    public function status(): ShiftStatus
    {
        if ($this->report) {
            return $this->report->performed_by_id === $this->assigned_user_id ? ShiftStatus::Done : ShiftStatus::Covered;
        }

        return match (true) {
            now()->lt($this->startsAt()) => ShiftStatus::Upcoming,
            now()->lt($this->endsAt()) => ShiftStatus::InProgress,
            default => ShiftStatus::Missed,
        };
    }

    /** Morning before evening (the enum values do not sort that way). */
    public function scopeChronological(Builder $query): void
    {
        $query->orderBy('date')->orderByRaw("session = 'evening'");
    }

    /** For example "Sun, 22 Nov · Morning". */
    public function label(): string
    {
        return $this->date->format('D, j M').' · '.$this->session->getLabel();
    }

    /** For example "Rabu, 2 Desember · Pagi" (the day and session follow the current locale). Used in emails. */
    public function longLabel(): string
    {
        return $this->date->translatedFormat('l, j F').' · '.$this->session->getLabel();
    }

    /** For example "05.00–08.00", the way times are written in Indonesian. */
    public function timeRange(): string
    {
        return str_replace(':', '.', substr($this->starts_at, 0, 5).'–'.substr($this->ends_at, 0, 5));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
