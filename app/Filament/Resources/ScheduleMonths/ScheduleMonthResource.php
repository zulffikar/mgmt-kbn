<?php

namespace App\Filament\Resources\ScheduleMonths;

use App\Filament\Resources\ScheduleMonths\Pages\ListScheduleMonths;
use App\Filament\Resources\ScheduleMonths\Tables\ScheduleMonthsTable;
use App\Models\ScheduleMonth;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ScheduleMonthResource extends Resource
{
    protected static ?string $model = ScheduleMonth::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    protected static ?string $navigationLabel = 'Monthly schedules';

    protected static ?string $modelLabel = 'monthly schedule';

    protected static ?int $navigationSort = 10;

    public static function table(Table $table): Table
    {
        return ScheduleMonthsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScheduleMonths::route('/'),
        ];
    }
}
