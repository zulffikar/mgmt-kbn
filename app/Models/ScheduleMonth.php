<?php

namespace App\Models;

use App\Enums\ScheduleStatus;
use App\Notifications\SchedulePublished;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['month', 'status', 'published_at'])]
class ScheduleMonth extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return [
            'month' => 'date',
            'status' => ScheduleStatus::class,
            'published_at' => 'datetime',
        ];
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    /** Makes the month visible to members and emails each member their shifts. */
    public function publish(): void
    {
        $this->update(['status' => ScheduleStatus::Published, 'published_at' => now()]);

        User::whereIn('id', $this->shifts()->select('assigned_user_id'))
            ->get()
            ->each->notify(new SchedulePublished($this));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
