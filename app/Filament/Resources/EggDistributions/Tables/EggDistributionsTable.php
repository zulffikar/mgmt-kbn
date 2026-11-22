<?php

namespace App\Filament\Resources\EggDistributions\Tables;

use App\Models\EggDistribution;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EggDistributionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with('items')
                ->withSum('items', 'quantity')
                ->withCount('items'))
            ->defaultSort('distributed_on', 'desc')
            ->columns([
                TextColumn::make('distributed_on')
                    ->label('Date')
                    ->date('D, j M Y')
                    ->weight('bold'),
                TextColumn::make('my_share')
                    ->label('Your family')
                    ->state(fn (EggDistribution $record) => $record->items->firstWhere('user_id', auth()->id())?->quantity ?? 0)
                    ->suffix(' eggs'),
                TextColumn::make('items_sum_quantity')
                    ->label('Total')
                    ->suffix(' eggs'),
                TextColumn::make('items_count')
                    ->label('Families'),
                TextColumn::make('notes')
                    ->limit(40)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
