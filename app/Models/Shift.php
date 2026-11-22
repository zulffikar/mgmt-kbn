<?php

namespace App\Models;

use App\Enums\ShiftSession;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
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

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
