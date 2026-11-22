<?php

namespace App\Filament\Exports;

use App\Models\EggDistribution;
use App\Models\User;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** One row per distribution round, with a column for each member's eggs. */
class EggDistributionExporter extends Exporter
{
    protected static ?string $model = EggDistribution::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with('items')->orderBy('distributed_on');
    }

    public static function getColumns(): array
    {
        $members = collect(User::orderBy('name')->get(['id', 'name']))
            ->map(fn (User $user) => ExportColumn::make("member_{$user->id}")
                ->label($user->name)
                ->state(fn (EggDistribution $record) => $record->items->firstWhere('user_id', $user->id)?->quantity ?? 0))
            ->all();

        return [
            ExportColumn::make('date')->state(fn (EggDistribution $record) => $record->distributed_on->toDateString()),
            ExportColumn::make('total')->state(fn (EggDistribution $record) => $record->items->sum('quantity')),
            ...$members,
            ExportColumn::make('notes'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your egg distribution export has completed and '.Str::of('row')->counted($export->successful_rows).' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.Str::of('row')->counted($failedRowsCount).' failed to export.';
        }

        return $body;
    }
}
