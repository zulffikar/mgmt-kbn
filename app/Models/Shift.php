<?php

namespace App\Models;

use App\Enums\ScheduleStatus;
use App\Enums\ShiftSession;
use App\Enums\ShiftStatus;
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

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
