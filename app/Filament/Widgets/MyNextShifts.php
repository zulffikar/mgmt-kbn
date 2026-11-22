<?php

namespace App\Filament\Widgets;

use App\Enums\ShiftSession;
use App\Filament\Resources\Shifts\Tables\ShiftsTable;
use App\Filament\Resources\SwapRequests\SwapRequestResource;
use App\Models\Shift;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class MyNextShifts extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('My next shifts')
            ->query(fn (): Builder => Shift::query()
                ->openForChanges()
                ->where('assigned_user_id', auth()->id())
                ->whereDoesntHave('report')
                ->with('report')
                ->chronological()
                ->limit(5))
            ->paginated(false)
            ->emptyStateHeading('No upcoming shifts')
            ->emptyStateDescription('Shifts show here once a month is published.')
            ->columns([
                TextColumn::make('date')->date('D, j M')->weight('bold'),
                TextColumn::make('session')
                    ->badge()
                    ->color(fn (ShiftSession $state) => $state === ShiftSession::Morning ? 'warning' : 'info')
                    ->description(fn (Shift $record) => substr($record->starts_at, 0, 5).'–'.substr($record->ends_at, 0, 5)),
            ])
            ->recordUrl(fn (Shift $record) => ShiftsTable::reportUrl($record))
            ->headerActions([
                Action::make('swaps')
                    ->label('Swaps')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->color('gray')
                    ->url(fn () => SwapRequestResource::getUrl('index')),
            ]);
    }
}
