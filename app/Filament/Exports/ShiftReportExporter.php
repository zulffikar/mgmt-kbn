<?php

namespace App\Filament\Exports;

use App\Models\ShiftReport;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ShiftReportExporter extends Exporter
{
    protected static ?string $model = ShiftReport::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['shift.assignedUser', 'performedBy', 'reportedBy', 'tasks']);
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('date')
                ->state(fn (ShiftReport $record) => $record->shift->date->toDateString()),
            ExportColumn::make('session')
                ->state(fn (ShiftReport $record) => $record->shift->session->getLabel()),
            ExportColumn::make('assigned')
                ->label('Assigned member')
                ->state(fn (ShiftReport $record) => $record->shift->assignedUser->display_name),
            ExportColumn::make('performed_by')
                ->label('Done by')
                ->state(fn (ShiftReport $record) => $record->performedBy->display_name),
            ExportColumn::make('covered')
                ->state(fn (ShiftReport $record) => $record->performed_by_id === $record->shift->assigned_user_id ? 'No' : 'Yes'),
            ExportColumn::make('tasks')
                ->label('Tasks done')
                ->state(fn (ShiftReport $record) => $record->tasks->pluck('name')->join(', ')),
            ExportColumn::make('eggs_collected')->label('Eggs collected'),
            ExportColumn::make('notes'),
            ExportColumn::make('reported_by')
                ->label('Reported by')
                ->state(fn (ShiftReport $record) => $record->reportedBy->display_name),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your shift report export has completed and '.Str::of('row')->counted($export->successful_rows).' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.Str::of('row')->counted($failedRowsCount).' failed to export.';
        }

        return $body;
    }
}
