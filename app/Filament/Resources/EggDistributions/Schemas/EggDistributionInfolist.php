<?php

namespace App\Filament\Resources\EggDistributions\Schemas;

use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EggDistributionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        TextEntry::make('distributed_on')->label('Date')->date('l, j F Y'),
                        TextEntry::make('items_sum_quantity')
                            ->label('Total')
                            ->state(fn ($record) => $record->items->sum('quantity'))
                            ->suffix(' eggs'),
                        TextEntry::make('createdBy.name')->label('Recorded by'),
                        TextEntry::make('notes')->placeholder('—'),
                    ])
                    ->columns(['default' => 2]),
                Section::make('Eggs per family')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->schema([
                                TextEntry::make('user.name')->hiddenLabel()->weight('bold'),
                                TextEntry::make('quantity')->hiddenLabel()->suffix(' eggs'),
                            ])
                            ->columns(['default' => 2])
                            ->contained(false),
                    ]),
            ]);
    }
}
