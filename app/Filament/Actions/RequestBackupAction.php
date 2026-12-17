<?php

namespace App\Filament\Actions;

use App\Models\Shift;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

/**
 * "Need a backup": the member (or an admin) tells everyone a shift needs someone else. Every other
 * active member gets an email and a bell notice, and the shift shows on the dashboard until someone covers it.
 */
class RequestBackupAction
{
    private static function canManage(Shift $record): bool
    {
        return $record->assigned_user_id === auth()->id() || (bool) auth()->user()?->isAdmin();
    }

    public static function make(): Action
    {
        return Action::make('requestBackup')
            ->label('Need a backup')
            ->icon(Heroicon::OutlinedQuestionMarkCircle)
            ->iconButton()
            ->color('warning')
            ->tooltip('Need a backup: ask everyone to cover this shift')
            ->visible(fn (Shift $record) => self::canManage($record)
                && $record->backup_user_id === null
                && $record->backup_requested_at === null
                && ! $record->assignedUser->isAwayOn($record->date)
                && $record->canHaveBackup())
            ->modalHeading('Ask everyone for a backup?')
            ->modalDescription(fn (Shift $record) => $record->label().'. Every member gets an email and a notice in the app, and the first one to press Cover takes it. The shift stays yours until then.')
            ->modalSubmitActionLabel('Ask for a backup')
            ->schema([
                TextInput::make('note')->label('Reason (optional)')->placeholder('Ke luar kota')->maxLength(255),
            ])
            ->action(function (Shift $record, array $data) {
                try {
                    $record->requestBackup(auth()->user(), $data['note'] ?? null);
                } catch (RuntimeException $e) {
                    Notification::make()->title('Not sent')->body($e->getMessage())->warning()->send();

                    return;
                }

                Notification::make()->title('Everyone was asked to cover '.$record->label())->success()->send();
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancelBackupRequest')
            ->label('Cancel backup request')
            ->icon(Heroicon::OutlinedXCircle)
            ->iconButton()
            ->color('danger')
            ->tooltip('I can do it after all: cancel the backup request')
            ->visible(fn (Shift $record) => self::canManage($record)
                && $record->backup_user_id === null
                && $record->backup_requested_at !== null
                && $record->canHaveBackup())
            ->requiresConfirmation()
            ->modalHeading('Cancel the backup request?')
            ->modalDescription(fn (Shift $record) => $record->label().' stays with '.$record->assignedUser->display_name.' and no longer shows as needing a backup.')
            ->action(function (Shift $record) {
                $record->cancelBackupRequest(auth()->user());
                Notification::make()->title('Backup request cancelled')->success()->send();
            });
    }
}
