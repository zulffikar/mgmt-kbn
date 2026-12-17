<?php

namespace App\Filament\Widgets;

use App\Filament\Actions\RequestBackupAction;
use App\Filament\Resources\Shifts\Tables\ShiftRow;
use App\Filament\Resources\Shifts\Tables\ShiftsTable;
use App\Filament\Resources\SwapRequests\SwapRequestResource;
use App\Models\Shift;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class MyNextShifts extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('My next shifts')
            ->query(fn (): Builder => Shift::query()
                ->openForChanges()
                ->where(fn (Builder $q) => $q->where('assigned_user_id', auth()->id())->orWhere('backup_user_id', auth()->id()))
                ->whereDoesntHave('report')
                ->with('report')
                ->chronological()
                ->limit(5))
            ->paginated(false)
            ->emptyStateHeading('No upcoming shifts')
            ->emptyStateDescription('Shifts show here once a month is published.')
            ->columns(ShiftRow::columns(member: false, badge: true))
            ->recordUrl(fn (Shift $record) => ShiftsTable::reportUrl($record))
            ->recordActionsPosition(RecordActionsPosition::AfterColumns)
            ->recordActions([RequestBackupAction::make(), RequestBackupAction::cancel()])
            ->headerActions([
                Action::make('swaps')
                    ->label('Swaps')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->color('gray')
                    ->url(fn () => SwapRequestResource::getUrl('index')),
            ]);
    }
}
