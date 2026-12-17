<?php

namespace App\Filament\Resources\ShiftReports\Tables;

use App\Enums\ShiftSession;
use App\Filament\Exports\ShiftReportExporter;
use App\Filament\Resources\ShiftReports\ShiftReportResource;
use App\Models\ShiftReport;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ShiftReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['shift.assignedUser', 'performedBy', 'reportedBy', 'tasks'])
                ->join('shifts', 'shifts.id', '=', 'shift_reports.shift_id')
                ->select('shift_reports.*'))
            ->defaultSort(fn (Builder $query) => $query
                ->orderByDesc('shifts.date')
                ->orderByRaw("shifts.session = 'morning'"))
            ->columns([
                Split::make([
                    Stack::make([
                        TextColumn::make('shift.date')->date('j')->size(TextSize::Large)->weight(FontWeight::Medium)->alignCenter(),
                        TextColumn::make('weekday')
                            ->state(fn (ShiftReport $record) => $record->shift->date->format('D'))
                            ->size(TextSize::ExtraSmall)
                            ->color('gray')
                            ->alignCenter(),
                    ])->grow(false)->extraAttributes(['style' => 'width: 2.5rem; flex: none;']),
                    Stack::make([
                        TextColumn::make('performedBy.display_name')
                            ->label('Done by')
                            ->icon(fn (ShiftReport $record) => $record->shift->session === ShiftSession::Morning ? Heroicon::OutlinedSun : Heroicon::OutlinedMoon)
                            ->iconColor(fn (ShiftReport $record) => $record->shift->session === ShiftSession::Morning ? 'warning' : 'info')
                            ->weight(FontWeight::Medium)
                            // The month and session, then the first line of the note; tapping the row opens the whole report.
                            ->description(fn (ShiftReport $record) => collect([
                                $record->shift->date->format('M').' · '.$record->shift->session->getLabel(),
                                $record->notes ? Str::limit(Str::before($record->notes, "\n"), 40) : null,
                            ])->filter()->join(' · ')),
                    ]),
                    Stack::make([
                        TextColumn::make('eggs_collected')
                            ->formatStateUsing(fn (int $state) => $state.' '.($state === 1 ? 'egg' : 'eggs'))
                            ->weight(FontWeight::Medium)
                            ->alignEnd(),
                        // Only when something needs a look: a covered shift or a task left undone.
                        TextColumn::make('flag')
                            ->state(fn (ShiftReport $record) => self::flag($record))
                            ->badge()
                            ->color(fn (?string $state) => $state === 'Covered' ? 'warning' : 'danger')
                            ->alignEnd(),
                    ])->grow(false)->alignEnd(),
                ]),
            ])
            ->recordUrl(fn (ShiftReport $record) => ShiftReportResource::getUrl('edit', ['record' => $record]))
            ->hiddenFilterIndicators()
            ->filters([
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from'),
                        DatePicker::make('until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'], fn (Builder $q, $date) => $q->whereDate('shifts.date', '>=', $date))
                        ->when($data['until'], fn (Builder $q, $date) => $q->whereDate('shifts.date', '<=', $date))),
                SelectFilter::make('performed_by_id')
                    ->label('Done by')
                    ->options(fn () => User::options()),
                Filter::make('has_notes')
                    ->label('With notes')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->whereNotNull('notes')->where('notes', '!=', '')),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(ShiftReportExporter::class)
                    ->formats([ExportFormat::Xlsx])
                    ->columnMapping(false)
                    ->label('Export to Excel')
                    ->visible(fn () => auth()->user()?->isAdmin()),
            ]);
    }

    /** "Covered" when someone else did the shift; otherwise "n/m tasks" when a task was left undone. */
    private static function flag(ShiftReport $record): ?string
    {
        if ($record->performed_by_id !== $record->shift->assigned_user_id) {
            return 'Covered';
        }

        // Optional tasks (watering on a rainy day) never make a report look incomplete.
        $required = Task::active()->where('is_required', true)->pluck('id');
        $done = $required->intersect($record->tasks->pluck('id'))->count();

        return $done < $required->count() ? $done.'/'.$required->count().' required tasks' : null;
    }
}
