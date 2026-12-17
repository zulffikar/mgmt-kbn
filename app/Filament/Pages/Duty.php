<?php

namespace App\Filament\Pages;

use App\Filament\Actions\BackupShiftAction;
use App\Filament\Actions\RemindShiftAction;
use App\Filament\Actions\RequestBackupAction;
use App\Filament\Resources\Shifts\Tables\ShiftsTable;
use App\Models\ScheduleMonth;
use App\Models\Shift;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The middle "Action" button of the bottom bar: what to do right now. While the member's shift runs
 * (or ended today without a report) the button opens the report directly; otherwise this page shows
 * their shift later today, their next shift, or, for someone without shifts, who is on duty today.
 */
class Duty extends Page
{
    protected string $view = 'filament.pages.duty';

    protected static ?string $slug = 'action';

    protected static ?string $title = 'Action';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static bool $shouldRegisterNavigation = false;

    /** Shifts I am responsible for: my own without a backup, and the ones I cover. */
    private static function mine(): Builder
    {
        return Shift::query()
            ->whereHas('scheduleMonth', fn (Builder $q) => $q->where('status', 'published'))
            ->where(fn (Builder $q) => $q->where('backup_user_id', auth()->id())
                ->orWhere(fn (Builder $own) => $own->where('assigned_user_id', auth()->id())->whereNull('backup_user_id')))
            ->whereDoesntHave('report')
            ->chronological();
    }

    /** My shift of today that has started and still needs its report. */
    public static function shiftToReport(): ?Shift
    {
        return self::mine()->whereDate('date', today())->get()->first(fn (Shift $shift) => $shift->hasStarted());
    }

    /** Where the bottom bar's Action button goes: straight to the report while a shift needs one. */
    public static function buttonUrl(): string
    {
        $shift = self::shiftToReport();

        return $shift ? ShiftsTable::reportUrl($shift) : static::getUrl();
    }

    /** @return array{state: string, shift: ?Shift} now, later, next, or none */
    public function situation(): array
    {
        if ($shift = self::shiftToReport()) {
            return ['state' => 'now', 'shift' => $shift];
        }

        $next = self::mine()->whereDate('date', '>=', today())->get()->first(fn (Shift $shift) => ! $shift->hasStarted());

        return match (true) {
            $next === null => ['state' => 'none', 'shift' => null],
            $next->date->isToday() => ['state' => 'later', 'shift' => $next],
            default => ['state' => 'next', 'shift' => $next],
        };
    }

    /** @return Collection<int, Shift> */
    public function today(): Collection
    {
        return Shift::whereDate('date', today())
            ->whereHas('scheduleMonth', fn (Builder $q) => $q->where('status', 'published'))
            ->with(['assignedUser', 'backupUser', 'report', 'scheduleMonth'])
            ->chronological()
            ->get();
    }

    public function calendarUrl(Shift $shift): ?string
    {
        $month = ScheduleMonth::find($shift->schedule_month_id);

        return $month ? route('calendar.month', $month) : null;
    }

    /** The named action for $shift, or null when it does not apply (rendering by itself does not check visible()). */
    public function shiftAction(string $name, Shift $shift): ?Action
    {
        $action = ($this->{$name.'Action'})(['shift' => $shift->id]);

        return $action->isVisible() ? $action : null;
    }

    private static function forShift(Action $action): Action
    {
        return $action->record(fn (array $arguments) => Shift::find($arguments['shift'] ?? null));
    }

    public function requestBackupAction(): Action
    {
        return self::forShift(RequestBackupAction::make())->button()->outlined()->size('sm')->color('gray');
    }

    public function cancelBackupRequestAction(): Action
    {
        return self::forShift(RequestBackupAction::cancel())->button()->outlined()->size('sm');
    }

    public function remindAction(): Action
    {
        return self::forShift(RemindShiftAction::make());
    }

    public function coverAction(): Action
    {
        return self::forShift(BackupShiftAction::make());
    }
}
