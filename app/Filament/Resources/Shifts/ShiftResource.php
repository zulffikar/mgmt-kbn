<?php

namespace App\Filament\Resources\Shifts;

use App\Enums\ScheduleStatus;
use App\Filament\Resources\Shifts\Pages\EditShift;
use App\Filament\Resources\Shifts\Pages\ListShifts;
use App\Filament\Resources\Shifts\Schemas\ShiftForm;
use App\Filament\Resources\Shifts\Tables\ShiftsTable;
use App\Models\Shift;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ShiftResource extends Resource
{
    protected static ?string $model = Shift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Schedule';

    protected static ?string $modelLabel = 'shift';

    protected static ?string $slug = 'schedule';

    protected static ?int $navigationSort = 1;

    /** Members only see published months; admins also see drafts. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['assignedUser', 'backupUser', 'scheduleMonth', 'report.performedBy'])
            ->when(! auth()->user()?->isAdmin(), fn (Builder $query) => $query
                ->whereHas('scheduleMonth', fn (Builder $q) => $q->where('status', ScheduleStatus::Published)));
    }

    public static function form(Schema $schema): Schema
    {
        return ShiftForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ShiftsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShifts::route('/'),
            'edit' => EditShift::route('/{record}/edit'),
        ];
    }
}
