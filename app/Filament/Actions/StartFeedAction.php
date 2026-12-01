<?php

namespace App\Filament\Actions;

use App\Models\FeedPurchase;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

/** Admin: the first bag of a purchase was opened. Only one lot is in use at a time. */
class StartFeedAction
{
    public static function make(): Action
    {
        return Action::make('startFeed')
            ->label('Start using')
            ->icon(Heroicon::OutlinedPlay)
            ->button()
            ->size(Size::Small)
            ->visible(fn (FeedPurchase $record) => auth()->user()?->isAdmin() && $record->started_on === null)
            ->modalHeading('Start using this feed')
            ->modalDescription(fn () => FeedPurchase::running()->exists()
                ? 'Another lot is still in use. Mark it finished first.'
                : 'Pick the day the first bag was opened.')
            ->modalSubmitActionLabel('Start')
            ->schema(fn (FeedPurchase $record) => [
                DatePicker::make('on')->label('First used on')->default(today())->minDate($record->purchased_on)->maxDate(today())->required(),
            ])
            ->action(function (FeedPurchase $record, array $data) {
                abort_unless(auth()->user()?->isAdmin(), 403);

                try {
                    $record->start($data['on']);
                } catch (RuntimeException $e) {
                    Notification::make()->title('Not possible')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Feed is now in use')->success()->send();
            });
    }
}
