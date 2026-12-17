<?php

namespace App\Filament\Widgets;

use App\Filament\Actions\BackupShiftAction;
use App\Filament\Actions\MarkShiftDoneAction;
use App\Filament\Actions\RemindShiftAction;
use App\Filament\Actions\RequestBackupAction;
use App\Filament\Resources\Shifts\Tables\ShiftRow;
use App\Filament\Resources\Shifts\Tables\ShiftsTable;
use App\Models\Shift;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Enums\Size;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class TodayShifts extends TableWidget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Today')
            ->query(fn (): Builder => Shift::query()
                ->whereDate('date', today())
                ->whereHas('scheduleMonth', fn (Builder $q) => $q->where('status', 'published'))
                ->with(['assignedUser', 'backupUser', 'scheduleMonth', 'report.performedBy'])
                ->chronological())
            ->paginated(false)
            ->emptyStateHeading('No shifts today')
            ->columns(ShiftRow::columns())
            ->recordUrl(fn (Shift $record) => ShiftsTable::reportUrl($record))
            ->recordActionsPosition(RecordActionsPosition::AfterColumns)
            ->recordActions([
                Action::make('report')
                    ->label('Fill report')
                    ->button()
                    ->size(Size::Small)
                    ->url(fn (Shift $record) => ShiftsTable::reportUrl($record))
                    ->visible(fn (Shift $record) => ! $record->report && ShiftsTable::reportUrl($record) !== null),
                RemindShiftAction::make(),
                BackupShiftAction::make(),
                BackupShiftAction::remove(),
                RequestBackupAction::make(),
                RequestBackupAction::cancel(),
                ActionGroup::make([MarkShiftDoneAction::make()]),
            ]);
    }
}
