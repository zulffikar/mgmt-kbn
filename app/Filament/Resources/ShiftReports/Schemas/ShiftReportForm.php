<?php

namespace App\Filament\Resources\ShiftReports\Schemas;

use App\Enums\ScheduleStatus;
use App\Models\Shift;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ShiftReportForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Shift')
                    ->schema([
                        Select::make('shift_id')
                            ->label('Shift')
                            ->relationship(
                                'shift',
                                'date',
                                // On create: shifts that have started, have no report yet, and are published.
                                fn (Builder $query, string $operation) => $query
                                    ->with('assignedUser')
                                    ->when($operation === 'create', fn (Builder $q) => $q
                                        ->doesntHave('report')
                                        ->whereDate('date', '<=', today())
                                        ->whereHas('scheduleMonth', fn (Builder $m) => $m->where('status', ScheduleStatus::Published)))
                                    ->reorder()
                                    ->orderByDesc('date')
                                    ->orderByRaw("session = 'morning'"),
                            )
                            ->getOptionLabelFromRecordUsing(fn (Shift $record) => $record->label().' — '.$record->assignedUser->display_name)
                            ->default(fn () => request()->integer('shift') ?: null)
                            ->disabledOn('edit')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->preload()
                            ->searchable(false),
                        Select::make('performed_by_id')
                            ->label('Done by')
                            ->helperText('Who actually did this shift. Change it if someone covered.')
                            ->options(fn () => User::where('is_active', true)->orderBy('name')->get()->pluck('display_name', 'id'))
                            ->default(fn () => auth()->id())
                            ->required(),
                    ]),
                Section::make('Tasks')
                    ->schema([
                        CheckboxList::make('tasks')
                            ->hiddenLabel()
                            ->relationship('tasks', 'name', fn (Builder $query) => $query->active())
                            ->bulkToggleable(),
                    ]),
                Section::make('Eggs and notes')
                    ->schema([
                        TextInput::make('eggs_collected')
                            ->label('Eggs collected')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(1000)
                            ->default(0)
                            ->required()
                            ->suffix('eggs'),
                        Textarea::make('notes')
                            ->placeholder('Anything worth recording: a sick or dead chicken, repairs needed, plants…')
                            ->rows(4),
                    ]),
            ]);
    }
}
