<?php

namespace App\Filament\Actions;

use App\Models\Shift;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

/**
 * Covers a shift while its member is away. Any member can be the backup of someone else's shift
 * without approval; the assigned member stays the owner. An admin can name any member, or replace one.
 */
class BackupShiftAction
{
    private static function isAdmin(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function make(): Action
    {
        return Action::make('cover')
            ->label('Cover')
            ->icon(Heroicon::OutlinedHandRaised)
            ->iconButton()
            ->color('gray')
            ->tooltip(fn (Shift $record) => 'Cover '.$record->assignedUser->display_name.' (be the backup)')
            // Never on my own shift (I ask for a backup instead); admins may replace someone else's backup.
            ->visible(fn (Shift $record) => $record->canHaveBackup()
                && $record->assigned_user_id !== auth()->id()
                && (self::isAdmin() || $record->backup_user_id === null))
            ->modalHeading(fn (Shift $record) => self::isAdmin()
                ? 'Backup for '.$record->assignedUser->display_name
                : 'Be the backup for '.$record->assignedUser->display_name.'?')
            ->modalDescription(fn (Shift $record) => $record->label().'. '.$record->assignedUser->display_name
                .' stays on the schedule. The backup gets the reminder, and a report they fill counts as covered.')
            ->modalSubmitActionLabel(fn () => self::isAdmin() ? 'Save backup' : 'Be the backup')
            ->fillForm(fn (Shift $record) => ['backup_user_id' => $record->backup_user_id ?? auth()->id()])
            ->schema(fn (Shift $record) => [
                Select::make('backup_user_id')
                    ->label('Backup')
                    ->options(fn () => User::where('is_active', true)->whereKeyNot($record->assigned_user_id)->orderBy('name')->get()->pluck('display_name', 'id'))
                    ->required()
                    ->visible(self::isAdmin()),
                Textarea::make('backup_note')->label('Note (optional)')->rows(2)->maxLength(255),
            ])
            ->action(function (Shift $record, array $data) {
                $admin = self::isAdmin();
                $backup = $admin ? User::findOrFail($data['backup_user_id']) : auth()->user();

                try {
                    $record->setBackup($backup, auth()->user(), $data['backup_note'] ?? null, replace: $admin);
                } catch (RuntimeException $e) {
                    Notification::make()->title('Backup not saved')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title($backup->is(auth()->user()) ? 'You are the backup' : $backup->display_name.' is the backup')
                    ->body($record->label())->success()->send();
            });
    }

    /** "Undo" for the backup themselves; "Remove backup" for the assigned member or an admin. */
    public static function remove(): Action
    {
        return Action::make('removeBackup')
            ->label(fn (Shift $record) => $record->backup_user_id === auth()->id() ? 'Undo' : 'Remove backup')
            ->icon(Heroicon::OutlinedXMark)
            ->iconButton()
            ->color('danger')
            ->tooltip(fn (Shift $record) => $record->backup_user_id === auth()->id() ? 'Undo: stop being the backup' : 'Remove the backup')
            ->visible(fn (Shift $record) => $record->backup_user_id !== null && $record->canHaveBackup()
                && (self::isAdmin() || in_array(auth()->id(), [$record->assigned_user_id, $record->backup_user_id], true)))
            ->requiresConfirmation()
            ->modalHeading(fn (Shift $record) => 'Remove '.$record->backupUser?->display_name.' as backup?')
            ->modalDescription(fn (Shift $record) => $record->label().' goes back to '.$record->assignedUser->display_name.'. Both are told.')
            ->action(function (Shift $record) {
                if (! $record->canHaveBackup()) {
                    Notification::make()->title('This shift no longer needs a backup')->warning()->send();

                    return;
                }

                $record->clearBackup(auth()->user());
                Notification::make()->title('Backup removed')->success()->send();
            });
    }
}
