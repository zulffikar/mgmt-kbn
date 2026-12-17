<?php

namespace App\Filament\Actions;

use App\Models\Shift;
use App\Models\ShiftReport;
use App\Models\Task;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Lets an admin mark a shift as done without the member filling a report: used when the admin
 * handled the shift. It creates a normal report with every active task ticked.
 */
class MarkShiftDoneAction
{
    public static function make(): Action
    {
        return Action::make('markDone')
            ->label('Mark as done')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->modalHeading(fn (Shift $record) => 'Mark '.$record->label().' as done')
            ->modalDescription('Ticks every task and records who handled the shift. Add the eggs if you collected any.')
            ->modalSubmitActionLabel('Mark as done')
            ->visible(fn (Shift $record) => auth()->user()?->isAdmin() && ! $record->report && $record->hasStarted())
            ->schema([
                Select::make('performed_by_id')
                    ->label('Handled by')
                    ->options(fn () => User::where('is_active', true)->orderBy('name')->get()->pluck('display_name', 'id'))
                    ->default(fn () => auth()->id())
                    ->required(),
                TextInput::make('eggs_collected')->label('Eggs collected')->numeric()->integer()->minValue(0)->maxValue(1000)->default(0)->required()->suffix('eggs'),
                Textarea::make('notes')->rows(2),
            ])
            ->action(function (Shift $record, array $data) {
                abort_unless(auth()->user()?->isAdmin(), 403);

                if ($record->report()->exists()) {
                    Notification::make()->title('This shift already has a report')->warning()->send();

                    return;
                }

                $report = ShiftReport::create([
                    'shift_id' => $record->id,
                    'performed_by_id' => $data['performed_by_id'],
                    'reported_by_id' => auth()->id(),
                    'eggs_collected' => $data['eggs_collected'],
                    'notes' => $data['notes'] ?: null,
                ]);
                // Only the required tasks: whether the optional ones were done is not known.
                $report->tasks()->sync(Task::active()->where('is_required', true)->pluck('id'));

                Notification::make()->title($record->label().' marked as done')->success()->send();
            });
    }
}
