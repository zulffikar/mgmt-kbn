<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Eggs handed to one family on one day. A family can receive eggs many times. */
#[Fillable(['distributed_on', 'user_id', 'egg_batch_id', 'quantity', 'notes', 'created_by_id'])]
class EggDistribution extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return ['distributed_on' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(EggBatch::class, 'egg_batch_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** A family recorded with 0 eggs: skipped this round (away, not receiving), so the batch list can tell it from "not yet". */
    public function isSkipped(): bool
    {
        return $this->quantity === 0;
    }

    /** Eggs collected, plus adjustments (signed), minus eggs distributed. */
    public static function stock(): int
    {
        return (int) ShiftReport::sum('eggs_collected') + (int) EggAdjustment::sum('quantity') - (int) static::sum('quantity');
    }

    /** Eggs a record may hold: the current stock plus what the record already holds (when editing). */
    public static function available(?self $distribution = null): int
    {
        return static::stock() + (int) $distribution?->quantity;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
