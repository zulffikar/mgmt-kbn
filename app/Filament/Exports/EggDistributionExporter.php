<?php

namespace App\Filament\Exports;

use App\Models\EggDistribution;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** One row per distribution: date, family, eggs, notes. */
class EggDistributionExporter extends Exporter
{
    protected static ?string $model = EggDistribution::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['user', 'batch'])->reorder('distributed_on')->orderBy('id');
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('date')->state(fn (EggDistribution $record) => $record->distributed_on->toDateString()),
            ExportColumn::make('batch')->state(fn (EggDistribution $record) => $record->batch?->number),
            ExportColumn::make('family')->state(fn (EggDistribution $record) => $record->user->display_name),
            ExportColumn::make('eggs')->state(fn (EggDistribution $record) => $record->quantity),
            ExportColumn::make('status')->state(fn (EggDistribution $record) => $record->isSkipped() ? 'Skipped' : 'Given'),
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
