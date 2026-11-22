<?php

namespace App\Filament\Resources\ShiftReports\Tables;

use App\Filament\Exports\ShiftReportExporter;
use App\Models\ShiftReport;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ShiftReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['shift.assignedUser', 'performedBy', 'reportedBy', 'tasks'])
                ->join('shifts', 'shifts.id', '=', 'shift_reports.shift_id')
                ->select('shift_reports.*'))
            ->defaultSort(fn (Builder $query) => $query
                ->orderByDesc('shifts.date')
                ->orderByRaw("shifts.session = 'morning'"))
            ->columns([
                TextColumn::make('shift')
                    ->label('Shift')
                    ->state(fn (ShiftReport $record) => $record->shift->label()),
                TextColumn::make('performedBy.display_name')
                    ->label('Done by')
                    ->description(fn (ShiftReport $record) => $record->performed_by_id !== $record->shift->assigned_user_id
                        ? 'Covering '.$record->shift->assignedUser->display_name
                        : null),
                TextColumn::make('tasks_done')
                    ->label('Tasks')
                    ->state(fn (ShiftReport $record) => $record->tasks->count().'/'.Task::active()->count())
                    ->tooltip(fn (ShiftReport $record) => $record->tasks->pluck('name')->join(', ') ?: 'None'),
                TextColumn::make('eggs_collected')
                    ->label('Eggs'),
                TextColumn::make('notes')
                    ->limit(60)
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('reportedBy.display_name')
                    ->label('Reported by')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Last updated')
                    ->since()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from'),
                        DatePicker::make('until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'], fn (Builder $q, $date) => $q->whereDate('shifts.date', '>=', $date))
                        ->when($data['until'], fn (Builder $q, $date) => $q->whereDate('shifts.date', '<=', $date))),
                SelectFilter::make('performed_by_id')
                    ->label('Done by')
                    ->options(fn () => User::options()),
                Filter::make('has_notes')
                    ->label('With notes')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereNotNull('notes')->where('notes', '!=', '')),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(ShiftReportExporter::class)
                    ->formats([ExportFormat::Xlsx])
                    ->columnMapping(false)
                    ->label('Export to Excel')
                    ->visible(fn () => auth()->user()?->isAdmin()),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
