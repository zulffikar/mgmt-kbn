<?php

namespace App\Filament\Actions;

use App\Models\EggBatch;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/** Lets an admin start the next batch (round) of handing out eggs. The previous one is then finished. */
class StartEggBatchAction
{
    public static function make(): Action
    {
        return Action::make('startBatch')
            ->label('Start new batch')
            ->icon(Heroicon::OutlinedPlusCircle)
            ->color('gray')
            ->visible(fn () => auth()->user()?->isAdmin())
            ->modalHeading(fn () => 'Start batch '.((int) EggBatch::max('number') + 1))
            ->modalDescription(fn () => ($current = EggBatch::current())
                ? "{$current->label()} is running. Starting a new batch finishes it; later records go to the new one."
                : 'This is the first batch.')
            ->modalSubmitActionLabel('Start batch')
            ->schema([
                DatePicker::make('started_on')->label('Start date')->default(today())->maxDate(today())->required(),
                TextInput::make('note')->maxLength(150)->placeholder('Optional'),
            ])
            ->action(function (array $data) {
                abort_unless(auth()->user()?->isAdmin(), 403);

                $batch = EggBatch::startNext($data['started_on'], $data['note'] ?? null);

                Notification::make()->title($batch->label().' started')->success()->send();
            });
    }
}
