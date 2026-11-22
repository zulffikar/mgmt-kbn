<?php

namespace App\Filament\Resources\Shifts\Schemas;

use App\Models\Shift;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class ShiftForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('shift')
                    ->state(fn (Shift $record) => $record->label())
                    ->columnSpanFull(),
                Select::make('assigned_user_id')
                    ->label('Assigned member')
                    ->options(fn () => User::where('is_active', true)->orderBy('name')->get()->pluck('display_name', 'id'))
                    ->required()
                    ->columnSpanFull(),
                TimePicker::make('starts_at')->seconds(false)->required(),
                TimePicker::make('ends_at')->seconds(false)->required()->after('starts_at'),
            ]);
    }
}
