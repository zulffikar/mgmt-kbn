<?php

namespace App\Filament\Resources\EggDistributions\Schemas;

use App\Models\EggDistribution;
use App\Models\User;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class EggDistributionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('distributed_on')
                    ->label('Date')
                    ->default(today())
                    ->maxDate(today())
                    ->required(),
                Select::make('user_id')
                    ->label('Family')
                    ->options(fn (?EggDistribution $record) => User::where('is_active', true)
                        ->when($record, fn ($query) => $query->orWhereKey($record->user_id))
                        ->orderBy('name')
                        ->get()
                        ->pluck('display_name', 'id'))
                    ->required(),
                TextInput::make('quantity')
                    ->label('Total eggs')
                    ->helperText(fn (?EggDistribution $record) => 'In stock: '.EggDistribution::available($record).' eggs.')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->suffix('eggs')
                    ->required()
                    ->rules([
                        fn (?EggDistribution $record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                            $available = EggDistribution::available($record);
                            if ((int) $value > $available) {
                                $fail("Only {$available} eggs are in stock.");
                            }
                        },
                    ]),
                Textarea::make('notes')->rows(2),
            ]);
    }
}
