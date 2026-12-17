<?php

namespace App\Filament\Resources\Shifts\Tables;

use App\Enums\ScheduleStatus;
use App\Enums\ShiftSession;
use App\Filament\Actions\BackupShiftAction;
use App\Filament\Actions\MarkShiftDoneAction;
use App\Filament\Actions\RemindShiftAction;
use App\Filament\Actions\RequestBackupAction;
use App\Filament\Actions\RequestSwapAction;
use App\Filament\Exports\ShiftExporter;
use App\Filament\Resources\ShiftReports\ShiftReportResource;
use App\Models\ScheduleMonth;
use App\Models\Shift;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ShiftsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->chronological())
            // Tapping a row opens its report (or the form to fill it in).
            ->recordUrl(fn (Shift $record) => self::reportUrl($record))
            ->paginated(false)
            ->columns(ShiftRow::columns())
            // The filters below stay available in the funnel menu, but their chips do not take a row of the phone screen.
            ->hiddenFilterIndicators()
            ->filters([
                SelectFilter::make('schedule_month_id')
                    ->label('Month')
                    ->options(fn () => ScheduleMonth::orderByDesc('month')->get()
                        ->mapWithKeys(fn (ScheduleMonth $m) => [$m->id => $m->month->format('F Y')]))
                    ->default(fn () => self::defaultMonthId()),
                SelectFilter::make('assigned_user_id')
                    ->label('Member')
                    ->options(fn () => User::options()),
                SelectFilter::make('session')
                    ->options(ShiftSession::class),
                Filter::make('upcoming')
                    ->label('Hide past days')
                    ->toggle()
                    ->default()
                    ->query(fn (Builder $query) => $query->whereDate('date', '>=', today())),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(ShiftExporter::class)
                    ->formats([ExportFormat::Xlsx])
                    ->columnMapping(false)
                    ->label('Export attendance')
                    ->visible(fn () => auth()->user()?->isAdmin()),
            ])
            ->recordActionsPosition(RecordActionsPosition::AfterColumns)
            ->recordActions([
                Action::make('report')
                    ->label(fn (Shift $record) => $record->report ? 'View report' : 'Fill report')
                    ->icon(fn (Shift $record) => $record->report ? Heroicon::OutlinedDocumentText : Heroicon::OutlinedPencilSquare)
                    ->button()
                    ->size(Size::Small)
                    ->color(fn (Shift $record) => $record->report ? 'gray' : 'primary')
                    ->url(fn (Shift $record) => self::reportUrl($record))
                    ->visible(fn (Shift $record) => self::reportUrl($record) !== null && ! $record->report),
                RemindShiftAction::make(),
                BackupShiftAction::make(),
                BackupShiftAction::remove(),
                RequestBackupAction::make(),
                RequestBackupAction::cancel(),
                RequestSwapAction::forRow()->button()->outlined()->size(Size::Small)->icon(null),
                // Admin extras stay behind one menu so a row keeps its single main action.
                ActionGroup::make([
                    MarkShiftDoneAction::make(),
                    EditAction::make()->label('Reassign'),
                ]),
            ]);
    }

    /**
     * The month to open on: the one with the member's next shift (admins: the next shift of anyone),
     * so the list is not empty on the last day of a month.
     */
    public static function defaultMonthId(): ?int
    {
        $user = auth()->user();
        $next = fn (bool $onlyMine) => Shift::query()
            ->whereDate('date', '>=', today())
            ->when(! $user?->isAdmin(), fn (Builder $q) => $q->whereHas('scheduleMonth', fn (Builder $m) => $m->where('status', ScheduleStatus::Published)))
            ->when($onlyMine, fn (Builder $q) => $q->where('assigned_user_id', $user?->id))
            ->chronological()
            ->value('schedule_month_id');

        return ($user?->isAdmin() ? null : $next(true))
            ?? $next(false)
            ?? ScheduleMonth::where('month', now()->startOfMonth()->toDateString())->value('id');
    }

    /** Reports can be filled in from the start of the shift. */
    public static function reportUrl(Shift $record): ?string
    {
        return match (true) {
            (bool) $record->report => ShiftReportResource::getUrl('edit', ['record' => $record->report]),
            now()->gte($record->startsAt()) => ShiftReportResource::getUrl('create', ['shift' => $record->id]),
            default => null,
        };
    }
}
