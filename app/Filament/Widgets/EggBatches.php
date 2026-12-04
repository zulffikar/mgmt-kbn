<?php

namespace App\Filament\Widgets;

use App\Models\EggBatch;
use App\Models\EggDistribution;
use Filament\Widgets\Widget;

/**
 * The egg rounds, newest first: for each batch every member (the admin without shifts included)
 * and whether they received eggs yet. Open to every member, so everyone can see who is still waiting.
 */
class EggBatches extends Widget
{
    /** Shown only on the Eggs page. */
    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.egg-batches';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $batches = EggBatch::orderByDesc('number')->get()->map(function (EggBatch $batch) {
            $roster = $batch->roster();

            return [
                'batch' => $batch,
                'roster' => $roster,
                'received' => $roster->where('received', true)->count(),
                'skipped' => $roster->where('skipped', true)->count(),
                'eggs' => $batch->is_archive ? null : $roster->sum('eggs'),
            ];
        });

        return [
            'batches' => $batches,
            // Records from before batches existed, until `eggs:setup-batches` files them.
            'unbatched' => EggDistribution::whereNull('egg_batch_id')->count(),
            'currentId' => $batches->first()['batch']->id ?? null,
        ];
    }
}
