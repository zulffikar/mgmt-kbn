<?php

namespace App\Filament\Widgets;

use App\Enums\ShiftSession;
use App\Filament\Actions\MarkShiftDoneAction;
use App\Filament\Resources\Shifts\Tables\ShiftsTable;
use App\Models\Shift;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class TodayShifts extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Today')
            ->stackedOnMobile()
            ->query(fn (): Builder => Shift::query()
                ->whereDate('date', today())
                ->whereHas('scheduleMonth', fn (Builder $q) => $q->where('status', 'published'))
                ->with(['assignedUser', 'report.performedBy'])
                ->chronological())
            ->paginated(false)
            ->emptyStateHeading('No shifts today')
            ->columns([
                TextColumn::make('session')
                    ->badge()
                    ->color(fn (ShiftSession $state) => $state === ShiftSession::Morning ? 'warning' : 'info')
                    ->description(fn (Shift $record) => substr($record->starts_at, 0, 5).'–'.substr($record->ends_at, 0, 5)),
                TextColumn::make('assignedUser.display_name')
                    ->label('Member')
                    ->weight('bold')
                    ->description(fn (Shift $record) => $record->report && $record->report->performed_by_id !== $record->assigned_user_id
                        ? 'Covered by '.$record->report->performedBy->display_name
                        : null),
                TextColumn::make('status')->state(fn (Shift $record) => $record->status())->badge(),
            ])
            ->recordUrl(fn (Shift $record) => ShiftsTable::reportUrl($record))
            ->recordActions([
                MarkShiftDoneAction::make(),
                Action::make('report')
                    ->label(fn (Shift $record) => $record->report ? 'View report' : 'Fill report')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (Shift $record) => ShiftsTable::reportUrl($record))
                    ->visible(fn (Shift $record) => ShiftsTable::reportUrl($record) !== null),
            ]);
    }
}
