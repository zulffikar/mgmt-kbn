<?php

namespace App\Filament\Resources\ScheduleMonths;

use App\Filament\Resources\ScheduleMonths\Pages\ListScheduleMonths;
use App\Filament\Resources\ScheduleMonths\Tables\ScheduleMonthsTable;
use App\Models\ScheduleMonth;
use App\Services\ScheduleGenerator;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use RuntimeException;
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

    /** Runs the generator and reports the result as a notification. */
    public static function generate(Carbon $month): void
    {
        try {
            $schedule = app(ScheduleGenerator::class)->generate($month);
        } catch (RuntimeException $e) {
            Notification::make()->title('Schedule not generated')->body($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()
            ->title($month->format('F Y').' generated as a draft')
            ->body($schedule->shifts()->count().' shifts. Review them, then publish so members can see them.')
            ->success()
            ->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScheduleMonths::route('/'),
        ];
    }
}
