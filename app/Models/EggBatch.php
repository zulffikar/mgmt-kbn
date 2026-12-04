<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One round of handing eggs to the members (Batch 8, Batch 9, ...). The highest number is the one
 * running now. Earlier rounds from before the app are archive batches: they have a date and count
 * as "every member received", but no per-member records.
 */
#[Fillable(['number', 'started_on', 'is_archive', 'note'])]
class EggBatch extends Model
{
    use LogsActivity;

    protected function casts(): array
    {
        return ['started_on' => 'date', 'is_archive' => 'boolean'];
    }

    public function distributions(): HasMany
    {
        return $this->hasMany(EggDistribution::class);
    }

    public function label(): string
    {
        return 'Batch '.$this->number;
    }

    /** The batch running now (highest number), or null before the first one. */
    public static function current(): ?self
    {
        return static::orderByDesc('number')->first();
    }

    /** The running batch; the first batch is started today when there is none yet. */
    public static function currentOrStart(): self
    {
        return static::current() ?? static::create(['number' => 1, 'started_on' => today()]);
    }

    /** Starts the next batch; the one before it is then finished. */
    public static function startNext(?string $on = null, ?string $note = null): self
    {
        return static::create([
            'number' => (int) static::max('number') + 1,
            'started_on' => $on ?? today(),
            'note' => $note ?: null,
        ]);
    }

    /**
     * Every active member (the admin who has no shifts included) and the eggs each got in this batch.
     *
     * @return Collection<int, array{user: User, eggs: int, received: bool, skipped: bool}>
     */
    public function roster(): Collection
    {
        $eggs = $this->distributions()->selectRaw('user_id, sum(quantity) as total')->groupBy('user_id')->pluck('total', 'user_id');

        return User::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $eggs->keys()))
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'user' => $user,
                'eggs' => (int) ($eggs[$user->id] ?? 0),
                'received' => $this->is_archive || (int) ($eggs[$user->id] ?? 0) > 0,
                // Recorded with 0 eggs only: skipped this round, not "not yet".
                'skipped' => ! $this->is_archive && $eggs->has($user->id) && (int) $eggs[$user->id] === 0,
            ]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
