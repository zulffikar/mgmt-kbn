<?php

namespace App\Filament\Widgets;

use App\Models\EggAdjustment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** The latest stock corrections, so everyone can see why the stock differs from collected minus given out. */
class EggAdjustmentsList extends TableWidget
{
    /** Shown only as the Eggs page footer, not auto-added to the Dashboard. */
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    /** Nothing to explain until the first adjustment. */
    public static function canView(): bool
    {
        return EggAdjustment::query()->exists();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Stock adjustments')
            ->stackedOnMobile()
            ->query(fn (): Builder => EggAdjustment::query()->with('createdBy')->latest('adjusted_on')->latest('id')->limit(10))
            ->paginated(false)
            ->emptyStateHeading('No adjustments yet')
            ->columns([
                TextColumn::make('adjusted_on')->label('Date')->date('D, j M Y')->weight('bold'),
                TextColumn::make('quantity')
                    ->label('Eggs')
                    ->formatStateUsing(fn (int $state) => ($state > 0 ? '+' : '').$state)
                    ->color(fn (int $state) => $state > 0 ? 'success' : 'danger')
                    ->badge(),
                TextColumn::make('reason')->wrap(),
                TextColumn::make('createdBy.display_name')->label('By'),
            ]);
    }
}
