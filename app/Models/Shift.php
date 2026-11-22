<?php

namespace App\Models;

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
        ];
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
