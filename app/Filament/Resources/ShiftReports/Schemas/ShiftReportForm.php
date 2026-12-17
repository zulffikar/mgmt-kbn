<?php

namespace App\Filament\Resources\ShiftReports\Schemas;

use App\Enums\ScheduleStatus;
use App\Models\Shift;
use App\Models\Task;
use App\Models\User;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/**
 * The shift report as one phone screen: the shift is already chosen, tasks are tap targets,
 * eggs have a stepper, and a note can start from a chip. See docs/scope.md, "Shift report".
 */
class ShiftReportForm
{
    /** Quick notes: chip label and the sentence it adds to the note. */
    public const NOTE_CHIPS = [
        'sick' => ['Sick', 'A chicken looks sick.'],
        'dead' => ['Died', 'A chicken died.'],
        'repair' => ['Repair', 'Needs repair:'],
        'feed' => ['Low feed', 'Feed is running low.'],
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                View::make('filament.reports.shift-banner')
                    ->viewData(fn (Get $get) => [
                        'shift' => ($id = $get('shift_id')) ? Shift::with('assignedUser')->find($id) : null,
                    ]),
                Section::make(fn (Get $get) => $get('shift_id') ? 'Different shift?' : 'Which shift?')
                    ->compact()
                    ->collapsible()
                    ->collapsed(fn (string $operation) => $operation === 'edit' || self::defaultShiftId() !== null)
                    ->schema([
                        Select::make('shift_id')
                            ->label('Shift')
                            ->live()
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
                            ->default(fn () => self::defaultShiftId())
                            ->disabledOn('edit')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->preload()
                            ->searchable(false),
                    ]),
                CheckboxList::make('tasks')
                    ->label('Tasks')
                    ->relationship('tasks', 'name', fn (Builder $query) => $query->active())
                    ->getOptionLabelFromRecordUsing(fn (Task $record) => $record->is_required ? $record->name : $record->name.' (optional)')
                    // Only the required tasks (feeding) must be ticked; watering on a rainy day may be left out.
                    ->rules([fn (): Closure => function (string $attribute, $value, Closure $fail) {
                        $missing = Task::active()->where('is_required', true)->whereKeyNot(array_map('intval', (array) $value))->pluck('name');
                        if ($missing->isNotEmpty()) {
                            $fail($missing->join(', ').' is required. Tick it once it is done.');
                        }
                    }])
                    ->extraAttributes(['class' => 'kbn-tasks']),
                ViewField::make('eggs_collected')
                    ->label('Eggs collected')
                    ->hiddenLabel()
                    ->view('filament.reports.egg-stepper')
                    ->default(0)
                    ->required()
                    ->rules(['integer', 'min:0', 'max:1000']),
                ViewField::make('notes')
                    ->label('Notes')
                    ->hiddenLabel()
                    ->view('filament.reports.note-chips')
                    ->viewData(['chips' => self::NOTE_CHIPS])
                    ->rules(['nullable', 'string']),
                Section::make('Someone else did this shift?')
                    ->description('Open this if a different member covered it.')
                    ->compact()
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        Select::make('performed_by_id')
                            ->label('Done by')
                            ->options(fn () => User::where('is_active', true)->orderBy('name')->get()->pluck('display_name', 'id'))
                            ->default(fn () => auth()->id())
                            ->required(),
                    ]),
            ]);
    }

    /**
     * The shift the member most likely wants to report: the one from the link (dashboard,
     * pop-up, schedule), else their most recent started shift that has no report yet.
     */
    public static function defaultShiftId(): ?int
    {
        if ($id = request()->integer('shift')) {
            return $id;
        }

        return Shift::query()
            ->where(fn (Builder $q) => $q->where('assigned_user_id', auth()->id())->orWhere('backup_user_id', auth()->id()))
            ->doesntHave('report')
            ->whereDate('date', '<=', today())
            ->whereHas('scheduleMonth', fn (Builder $m) => $m->where('status', ScheduleStatus::Published))
            ->get()
            ->filter(fn (Shift $shift) => $shift->hasStarted())
            ->sortByDesc(fn (Shift $shift) => $shift->startsAt())
            ->first()?->id;
    }
}
