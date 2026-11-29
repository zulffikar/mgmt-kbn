<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A correction of the egg stock. The quantity is signed: positive adds eggs, negative removes them. */
#[Fillable(['adjusted_on', 'quantity', 'reason', 'created_by_id'])]
class EggAdjustment extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return ['adjusted_on' => 'date'];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** Adds or removes eggs. Removing more than the stock holds is refused. */
    public static function record(User $by, int $quantity, string $reason, ?string $on = null): self
    {
        if ($quantity === 0) {
            throw new RuntimeException('Enter at least 1 egg.');
        }

        if ($quantity < 0 && -$quantity > EggDistribution::stock()) {
            throw new RuntimeException('Only '.EggDistribution::stock().' eggs are in stock.');
        }

        return static::create([
            'adjusted_on' => $on ?? today(),
            'quantity' => $quantity,
            'reason' => $reason,
            'created_by_id' => $by->id,
        ]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
