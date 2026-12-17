<?php

namespace App\Filament\Forms;

use App\Enums\ShiftPreference;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/** "My availability" on the profile and the member form: preferred session and an Away period. */
class AvailabilityFields
{
    public static function make(): Section
    {
        return Section::make('Availability')
            ->description('Who can do which shifts. Members set this on their profile; admins can set it for them.')
            ->schema([
                Select::make('shift_preference')
                    ->label('Sessions')
                    ->options(ShiftPreference::class)
                    ->default(ShiftPreference::Any)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->helperText('For example "Evening only" for someone who works in the morning. Used when the next month is generated; the total number of shifts stays the same.'),
                DatePicker::make('away_from')
                    ->label('Away from')
                    ->native(false)
                    ->displayFormat('D, j M Y')
                    ->live()
                    ->helperText('Leave empty to start today.'),
                DatePicker::make('away_until')
                    ->label('Away until')
                    ->native(false)
                    ->displayFormat('D, j M Y')
                    ->minDate(fn (Get $get) => $get('away_from') ?: today())
                    ->requiredWith('away_from')
                    ->helperText('For example out of town. Everyone is asked to cover your shifts in this period, and new schedules skip these days. Clear it when you are back.'),
                TextInput::make('away_note')
                    ->label('Away note (optional)')
                    ->placeholder('Ke luar kota')
                    ->maxLength(255),
            ]);
    }
}
