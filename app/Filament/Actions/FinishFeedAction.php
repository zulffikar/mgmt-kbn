<?php

namespace App\Filament\Actions;

use App\Models\FeedPurchase;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

/** Admin: the last of this purchase was used up. This fixes how many days it lasted. */
class FinishFeedAction
{
    public static function make(): Action
    {
        return Action::make('finishFeed')
            ->label('Mark finished')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->button()
            ->size(Size::Small)
            ->color('success')
            ->visible(fn (FeedPurchase $record) => auth()->user()?->isAdmin() && $record->status() === FeedPurchase::IN_USE)
            ->modalHeading('Mark this feed as finished')
            ->modalDescription('Pick the last day it was used. It then counts as one finished lot.')
            ->modalSubmitActionLabel('Mark finished')
            ->schema(fn (FeedPurchase $record) => [
                DatePicker::make('on')->label('Last used on')->default(today())->minDate($record->started_on)->maxDate(today())->required(),
            ])
            ->action(function (FeedPurchase $record, array $data) {
                abort_unless(auth()->user()?->isAdmin(), 403);

                try {
                    $record->finish($data['on']);
                } catch (RuntimeException $e) {
                    Notification::make()->title('Not possible')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('It lasted '.$record->daysUsed().' days')->success()->send();
            });
    }
}
