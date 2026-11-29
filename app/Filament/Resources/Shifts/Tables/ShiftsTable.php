<?php

namespace App\Filament\Resources\Shifts\Tables;

use App\Enums\ShiftSession;
use App\Filament\Actions\MarkShiftDoneAction;
use App\Filament\Actions\RequestSwapAction;
use App\Filament\Exports\ShiftExporter;
use App\Filament\Resources\ShiftReports\ShiftReportResource;
use App\Models\ScheduleMonth;
use App\Models\Shift;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ShiftsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->defaultSort(fn (Builder $query) => $query->chronological())
            ->defaultGroup(
                Group::make('date')
                    ->label('Date')
                    ->titlePrefixedWithLabel(false)
                    ->getTitleFromRecordUsing(fn (Shift $record) => $record->date->format('l, j F Y'))
                    ->collapsible()
            )
            ->groupingSettingsHidden()
            // Tapping a row opens its report (or the form to fill it in).
            ->recordUrl(fn (Shift $record) => self::reportUrl($record))
            ->paginated([20, 62, 'all'])
            ->defaultPaginationPageOption(62)
            ->columns([
                TextColumn::make('session')
                    ->badge()
                    ->color(fn (ShiftSession $state) => $state === ShiftSession::Morning ? 'warning' : 'info')
                    ->description(fn (Shift $record) => substr($record->starts_at, 0, 5).'–'.substr($record->ends_at, 0, 5)),
                TextColumn::make('assignedUser.display_name')
                    ->label('Member')
                    ->weight('bold')
                    ->description(fn (Shift $record) => $record->report && $record->report->performed_by_id !== $record->assigned_user_id
                        ? 'Covered by '.$record->report->performedBy->display_name
                        : null),
                TextColumn::make('status')
                    ->state(fn (Shift $record) => $record->status())
                    ->badge(),
                TextColumn::make('report.eggs_collected')
                    ->label('Eggs')
                    ->placeholder('—')
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('schedule_month_id')
                    ->label('Month')
                    ->options(fn () => ScheduleMonth::orderByDesc('month')->get()
                        ->mapWithKeys(fn (ScheduleMonth $m) => [$m->id => $m->month->format('F Y')]))
                    ->default(fn () => ScheduleMonth::where('month', now()->startOfMonth()->toDateString())->value('id')),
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
                Filter::make('mine')
                    ->label('My shifts only')
                    ->toggle()
                    // Members open on their own shifts; admins and the egg/month filters show everyone.
                    ->default(fn () => ! auth()->user()?->isAdmin())
                    ->query(fn (Builder $query) => $query->where('assigned_user_id', auth()->id())),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(ShiftExporter::class)
                    ->formats([ExportFormat::Xlsx])
                    ->columnMapping(false)
                    ->label('Export attendance')
                    ->visible(fn () => auth()->user()?->isAdmin()),
            ])
            ->recordActions([
                Action::make('report')
                    ->label(fn (Shift $record) => $record->report ? 'View report' : 'Fill report')
                    ->icon(fn (Shift $record) => $record->report ? Heroicon::OutlinedDocumentText : Heroicon::OutlinedPencilSquare)
                    ->color(fn (Shift $record) => $record->report ? 'gray' : 'primary')
                    ->url(fn (Shift $record) => self::reportUrl($record))
                    ->visible(fn (Shift $record) => self::reportUrl($record) !== null),
                RequestSwapAction::forRow(),
                MarkShiftDoneAction::make(),
                EditAction::make()->label('Reassign'),
            ]);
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
