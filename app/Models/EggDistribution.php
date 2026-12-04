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

    public const DEFAULT_QUANTITY = 6;

    /** Eggs pre-filled when recording a family (setting eggs.default_quantity, default 6); the admin can change it. */
    public static function defaultQuantity(): int
    {
        return (int) Setting::get('eggs.default_quantity', self::DEFAULT_QUANTITY);
    }

    /** The record a family already has in a batch (the newest one), if any. A family gets one record per batch. */
    public static function inBatchFor(?int $batchId, ?int $userId, ?int $ignoreId = null): ?self
    {
        if (! $batchId || ! $userId) {
            return null;
        }

        return static::where('egg_batch_id', $batchId)
            ->where('user_id', $userId)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->latest('id')
            ->first();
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
