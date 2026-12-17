<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['name', 'sort', 'is_active', 'is_required'])]
class Task extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_required' => 'boolean'];
    }

    public function scopeActive(Builder $query): void
    {
        // Required tasks (feeding) first, then the optional ones in their set order.
        $query->where('is_active', true)->orderByDesc('is_required')->orderBy('sort');
    }

    /** For example "Menyiram Tanaman (opsional)", used in emails and calendar entries. */
    public static function listForMembers(): string
    {
        return static::active()->get()
            ->map(fn (Task $task) => $task->name.($task->is_required ? '' : ' (opsional)'))
            ->join(', ');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
