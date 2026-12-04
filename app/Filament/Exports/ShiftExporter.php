<?php

namespace App\Filament\Exports;

use App\Models\Shift;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ShiftExporter extends Exporter
{
    protected static ?string $model = Shift::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['assignedUser', 'backupUser', 'report.performedBy'])->chronological();
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('date')
                ->state(fn (Shift $record) => $record->date->toDateString()),
            ExportColumn::make('session')
                ->state(fn (Shift $record) => $record->session->getLabel()),
            ExportColumn::make('assigned')
                ->label('Assigned member')
                ->state(fn (Shift $record) => $record->assignedUser->display_name),
            ExportColumn::make('backup')
                ->state(fn (Shift $record) => $record->backupUser?->display_name),
            ExportColumn::make('status')
                ->state(fn (Shift $record) => $record->status()->getLabel()),
            ExportColumn::make('done_by')
                ->label('Done by')
                ->state(fn (Shift $record) => $record->report?->performedBy->display_name),
            ExportColumn::make('eggs')
                ->state(fn (Shift $record) => $record->report?->eggs_collected),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your shift export has completed and '.Str::of('row')->counted($export->successful_rows).' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.Str::of('row')->counted($failedRowsCount).' failed to export.';
        }

        return $body;
    }
}
