<?php

namespace App\Filament\Widgets;

use App\Models\User;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Which families have received eggs, so everyone can see who has had their share and who has not yet. */
class EggRecipients extends TableWidget
{
    /** Shown only on the Eggs page. */
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Who received eggs')
            ->description('Every family and what it has received so far.')
            ->query(fn (): Builder => User::query()
                ->onSchedule()
                ->withSum('eggDistributions as eggs_total', 'quantity')
                ->withMax('eggDistributions as last_received_on', 'distributed_on')
                // Families that have received nothing yet come first, so they stand out; then the least served.
                ->orderByRaw('coalesce(eggs_total, 0) asc')
                ->orderBy('name'))
            ->paginated(false)
            ->emptyStateHeading('No families yet')
            ->columns([
                Split::make([
                    TextColumn::make('name')
                        ->formatStateUsing(fn (string $state, User $record) => $record->display_name)
                        ->weight(FontWeight::Medium)
                        ->description(fn (User $record) => $record->last_received_on
                            ? 'Last: '.date('D, j M', strtotime($record->last_received_on))
                            : 'Nothing received yet'),
                    TextColumn::make('eggs_total')
                        ->formatStateUsing(fn ($state) => (int) $state.' '.((int) $state === 1 ? 'egg' : 'eggs'))
                        ->badge()
                        ->color(fn ($state) => (int) $state > 0 ? 'success' : 'gray')
                        ->grow(false),
                ]),
            ]);
    }
}
