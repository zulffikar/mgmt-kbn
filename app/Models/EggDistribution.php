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

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
