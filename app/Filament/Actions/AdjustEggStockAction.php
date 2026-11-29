<?php

namespace App\Filament\Actions;

use App\Models\EggAdjustment;
use App\Models\EggDistribution;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

/** Lets an admin correct the egg stock: broken or eaten eggs (remove), eggs found or missed (add). */
class AdjustEggStockAction
{
    public static function make(): Action
    {
        return Action::make('adjustStock')
            ->label('Adjust stock')
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('gray')
            ->modalHeading('Adjust egg stock')
            ->modalDescription(fn () => 'In stock now: '.EggDistribution::stock().' eggs. Use this for broken or lost eggs, or eggs that were missed in a report.')
            ->modalSubmitActionLabel('Save adjustment')
            ->visible(fn () => auth()->user()?->isAdmin())
            ->schema([
                Radio::make('direction')
                    ->label('What happened?')
                    ->options(['remove' => 'Remove eggs (broken, eaten, lost)', 'add' => 'Add eggs (found, missed in a report)'])
                    ->default('remove')
                    ->required(),
                TextInput::make('quantity')->label('Number of eggs')->numeric()->integer()->minValue(1)->maxValue(10000)->required()->suffix('eggs'),
                Textarea::make('reason')->required()->rows(2)->maxLength(500)->placeholder('For example: 3 broke when collecting'),
                DatePicker::make('adjusted_on')->label('Date')->default(today())->maxDate(today())->required(),
            ])
            ->action(function (array $data) {
                abort_unless(auth()->user()?->isAdmin(), 403);

                try {
                    $adjustment = EggAdjustment::record(
                        auth()->user(),
                        ($data['direction'] === 'remove' ? -1 : 1) * (int) $data['quantity'],
                        $data['reason'],
                        $data['adjusted_on'],
                    );
                } catch (RuntimeException $e) {
                    Notification::make()->title('Not adjusted')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title('Stock adjusted')
                    ->body(($adjustment->quantity > 0 ? '+' : '').$adjustment->quantity.' eggs. In stock now: '.EggDistribution::stock().'.')
                    ->success()
                    ->send();
            });
    }
}
