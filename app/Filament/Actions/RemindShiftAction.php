<?php

namespace App\Filament\Actions;

use App\Models\Shift;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Anyone can nudge the member on a shift that still has no report. Each shift can be nudged once an
 * hour, so pressing it again does not spam the member.
 */
class RemindShiftAction
{
    public static function make(): Action
    {
        return Action::make('remind')
            ->label('Remind')
            ->icon(Heroicon::OutlinedBellAlert)
            ->iconButton()
            ->color('gray')
            ->visible(fn (Shift $record) => ! in_array(auth()->id(), [$record->assigned_user_id, $record->backup_user_id], true) && $record->canBeReminded())
            ->disabled(fn (Shift $record) => $record->remindableAgainAt() !== null)
            ->tooltip(fn (Shift $record) => ($at = $record->remindableAgainAt())
                ? 'Reminded already. Again after '.$at->format('H:i').'.'
                : 'Remind '.$record->responsibleUser()->display_name)
            ->requiresConfirmation()
            ->modalHeading(fn (Shift $record) => 'Remind '.$record->responsibleUser()->display_name.'?')
            ->modalDescription(fn (Shift $record) => 'They get a reminder for '.$record->label()
                .($record->responsibleUser()->notificationChannels() === ['database'] ? ' in the app (they have no real email address yet).' : ' by email and in the app.')
                .' A shift can be reminded once an hour.')
            ->modalSubmitActionLabel('Send reminder')
            ->action(function (Shift $record) {
                if (! $record->canBeReminded()) {
                    Notification::make()->title('This shift no longer needs a reminder')->warning()->send();

                    return;
                }

                if (! $record->remind(auth()->user())) {
                    Notification::make()->title('Already reminded')->body('Try again after '.$record->fresh()->remindableAgainAt()?->format('H:i').'.')->warning()->send();

                    return;
                }

                $member = $record->responsibleUser();
                Notification::make()
                    ->title('Reminder sent to '.$member->display_name)
                    ->body($member->notificationChannels() === ['database']
                        ? 'In the app only: they have no real email address (or turned emails off).'
                        : 'By email and in the app.')
                    ->success()
                    ->send();
            });
    }
}
