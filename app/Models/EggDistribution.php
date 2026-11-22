<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['distributed_on', 'notes', 'created_by_id'])]
class EggDistribution extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return ['distributed_on' => 'date'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(EggDistributionItem::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** Eggs collected minus eggs distributed. */
    public static function stock(): int
    {
        return (int) ShiftReport::sum('eggs_collected') - (int) EggDistributionItem::sum('quantity');
    }

    /**
     * Eggs this distribution may hand out: the current stock plus what it
     * already holds (when editing an existing distribution).
     */
    public static function available(?self $distribution = null): int
    {
        return static::stock() + (int) $distribution?->items()->sum('quantity');
    }

    /**
     * Equal share for every active member (one per family). The remainder
     * stays in stock for the next round.
     *
     * @return array<int, int> user id => quantity
     */
    public static function equalSplit(int $eggs): array
    {
        $members = User::where('is_active', true)->orderBy('name')->pluck('id');

        if ($members->isEmpty()) {
            return [];
        }

        $share = intdiv(max($eggs, 0), $members->count());

        return $members->mapWithKeys(fn (int $id) => [$id => $share])->all();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
