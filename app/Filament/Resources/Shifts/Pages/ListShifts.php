<?php

namespace App\Filament\Resources\Shifts\Pages;

use App\Filament\Resources\Shifts\ShiftResource;
use App\Filament\Resources\Shifts\Tables\ShiftsTable;
use App\Models\ScheduleMonth;
use App\Services\ShiftCalendar;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListShifts extends ListRecords
{
    protected static string $resource = ShiftResource::class;

    protected ?string $heading = 'Schedule';

    public function getTitle(): string
    {
        return 'Schedule';
    }

    /** One tap puts every shift of the month shown below in the member's phone calendar. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('calendar')
                ->label('Add to calendar')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->url(fn () => route('calendar.month', $this->calendarMonth()))
                ->visible(fn () => $this->calendarMonth() !== null),
        ];
    }

    /** The month in the filter, when it is published and the signed-in member has shifts in it. */
    private function calendarMonth(): ?ScheduleMonth
    {
        $user = auth()->user();
        $id = $this->tableFilters['schedule_month_id']['value'] ?? ShiftsTable::defaultMonthId();
        $month = $user && $id ? ScheduleMonth::find($id) : null;

        return $month && ShiftCalendar::shiftsFor($user, $month)->isNotEmpty() ? $month : null;
    }

    /** Members open on their own shifts; admins (who run the schedule) open on everyone's. */
    public function getTabs(): array
    {
        return [
            'mine' => Tab::make('Mine')->modifyQueryUsing(fn (Builder $query) => $query->where(fn (Builder $q) => $q->where('assigned_user_id', auth()->id())->orWhere('backup_user_id', auth()->id()))),
            'everyone' => Tab::make('Everyone'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return auth()->user()?->isAdmin() ? 'everyone' : 'mine';
    }
}
