<?php

namespace App\Filament\Actions;

use App\Models\Shift;
use App\Models\SwapRequest;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

/** Asks another member to take one of my shifts, from the Swaps page or from a row on the Schedule. */
class RequestSwapAction
{
    /** On the Swaps page: the member picks which of their shifts to offer. */
    public static function make(): Action
    {
        return self::build('request', 'Request a swap', fn () => [
            Select::make('shift_id')
                ->label('Your shift')
                ->options(fn () => self::shiftOptions(auth()->id()))
                ->required(),
        ], fn (Action $action, array $data) => Shift::findOrFail($data['shift_id']));
    }

    /** On a Schedule row: the shift is the row, so only the other member is asked for. */
    public static function forRow(): Action
    {
        return self::build('swap', 'Swap', fn () => [], fn (Action $action, array $data) => $action->getRecord())
            ->color('gray')
            ->modalHeading(fn (Shift $record) => 'Swap '.$record->label())
            ->visible(fn (Shift $record) => $record->assigned_user_id === auth()->id()
                && ! $record->report
                && array_key_exists($record->id, self::shiftOptions(auth()->id())));
    }

    /**
     * From the "needs backup" alert: I take the shift and offer one of mine in return. It is an ordinary
     * swap request to the shift's owner (my shift for theirs), so the schedule changes once they accept.
     */
    public static function offer(): Action
    {
        return Action::make('offerSwap')
            ->label('Swap')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->visible(fn (Shift $record) => $record->assigned_user_id !== auth()->id()
                && ! $record->hasStarted()
                && self::offerOptions($record) !== [])
            ->modalHeading(fn (Shift $record) => 'Swap with '.$record->assignedUser->display_name)
            ->modalDescription(fn (Shift $record) => 'You take '.$record->label().', and '.$record->assignedUser->display_name
                .' takes the shift you choose. They are notified, and the schedule changes when they accept.')
            ->modalSubmitActionLabel('Send swap offer')
            ->schema(fn (Shift $record) => [
                Select::make('shift_id')
                    ->label('Your shift they take in return')
                    ->options(self::offerOptions($record))
                    ->required(),
                Textarea::make('message')->rows(2),
            ])
            ->action(function (Shift $record, array $data) {
                try {
                    SwapRequest::ask(auth()->user(), Shift::findOrFail($data['shift_id']), $record->assignedUser, $record, $data['message'] ?? null);
                } catch (RuntimeException $e) {
                    Notification::make()->title('Swap offer not sent')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Swap offer sent to '.$record->assignedUser->display_name)->success()->send();
            });
    }

    /** My swappable shifts, without the days the owner is away (they could not take those). */
    private static function offerOptions(Shift $record): array
    {
        return collect(self::shiftOptions(auth()->id()))
            ->reject(fn (string $label, int $id) => $record->assignedUser->isAwayOn(Shift::find($id)->date))
            ->all();
    }

    private static function build(string $name, string $label, \Closure $shiftFields, \Closure $shift): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->modalSubmitActionLabel('Send request')
            ->modalDescription('The other member is notified by email and in the app. Nothing changes until they accept.')
            ->schema(fn () => [
                ...$shiftFields(),
                Select::make('recipient_id')
                    ->label('Ask')
                    ->options(fn () => User::onSchedule()->whereKeyNot(auth()->id())->orderBy('name')->get()->pluck('display_name', 'id'))
                    ->live()
                    ->afterStateUpdated(fn ($set) => $set('in_return_id', null))
                    ->required(),
                Select::make('in_return_id')
                    ->label('Their shift you take in return')
                    ->placeholder('None, they just take my shift')
                    ->options(fn (Get $get) => $get('recipient_id') ? self::shiftOptions((int) $get('recipient_id')) : [])
                    ->helperText('Optional.'),
                Textarea::make('message')->rows(2),
            ])
            ->action(function (Action $action, array $data) use ($shift) {
                try {
                    SwapRequest::ask(
                        auth()->user(),
                        $shift($action, $data),
                        User::findOrFail($data['recipient_id']),
                        $data['in_return_id'] ? Shift::findOrFail($data['in_return_id']) : null,
                        $data['message'] ?? null,
                    );
                } catch (RuntimeException $e) {
                    Notification::make()->title('Request not sent')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Request sent')->success()->send();
            });
    }

    /** @return array<int, string> upcoming shifts of a member that can still be swapped */
    public static function shiftOptions(int $userId): array
    {
        return Shift::openForChanges()
            ->where('assigned_user_id', $userId)
            ->chronological()
            ->get()
            ->reject->hasStarted()
            ->mapWithKeys(fn (Shift $shift) => [$shift->id => $shift->label()])
            ->all();
    }
}
