<?php

namespace App\Filament\Widgets;

use App\Models\EggAdjustment;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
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
            ->query(fn (): Builder => EggAdjustment::query()->with('createdBy')->latest('adjusted_on')->latest('id')->limit(10))
            ->paginated(false)
            ->emptyStateHeading('No adjustments yet')
            ->columns([
                Split::make([
                    Stack::make([
                        TextColumn::make('adjusted_on')->date('j')->size(TextSize::Large)->weight(FontWeight::Medium)->alignCenter(),
                        TextColumn::make('month')
                            ->state(fn (EggAdjustment $record) => $record->adjusted_on->format('M'))
                            ->size(TextSize::ExtraSmall)
                            ->color('gray')
                            ->alignCenter(),
                    ])->grow(false)->extraAttributes(['style' => 'width: 2.5rem; flex: none;']),
                    TextColumn::make('reason')
                        ->wrap()
                        ->description(fn (EggAdjustment $record) => 'by '.$record->createdBy?->display_name),
                    TextColumn::make('quantity')
                        ->formatStateUsing(fn (int $state) => ($state > 0 ? '+' : '').$state)
                        ->color(fn (int $state) => $state > 0 ? 'success' : 'danger')
                        ->badge()
                        ->grow(false),
                ]),
            ]);
    }
}
