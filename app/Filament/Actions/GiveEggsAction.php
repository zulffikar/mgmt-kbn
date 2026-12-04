<?php

namespace App\Filament\Actions;

use App\Filament\Resources\EggDistributions\Schemas\EggDistributionForm;
use App\Models\EggBatch;
use App\Models\EggDistribution;
use App\Models\User;
use App\Notifications\EggsReceived;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;

/**
 * Admin taps a member in the batch list to record eggs for them, skip them, or change what was recorded.
 * A member has one record per batch, so tapping again edits it. Arguments: batch (id) and user (id).
 */
class GiveEggsAction
{
    private static function batch(array $arguments): EggBatch
    {
        return EggBatch::where('is_archive', false)->findOrFail($arguments['batch']);
    }

    private static function member(array $arguments): User
    {
        return User::findOrFail($arguments['user']);
    }

    private static function record(array $arguments): ?EggDistribution
    {
        return EggDistribution::inBatchFor((int) $arguments['batch'], (int) $arguments['user']);
    }

    private static function isAdmin(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function make(): Action
    {
        return Action::make('giveEggs')
            ->visible(fn () => self::isAdmin())
            ->modalHeading(fn (array $arguments) => self::member($arguments)->display_name.' · '.self::batch($arguments)->label())
            ->modalDescription(fn (array $arguments) => ($record = self::record($arguments))
                ? 'Recorded: '.($record->isSkipped() ? 'skipped' : $record->quantity.' eggs').'. Saving changes this record.'
                : 'Nothing recorded for this family in this batch yet.')
            ->modalSubmitActionLabel('Save')
            ->fillForm(function (array $arguments) {
                $record = self::record($arguments);

                return [
                    'distributed_on' => $record?->distributed_on ?? today(),
                    'skip' => $record?->isSkipped() ?? false,
                    'quantity' => $record ? ($record->isSkipped() ? EggDistribution::defaultQuantity() : $record->quantity) : EggDistribution::defaultQuantity(),
                    'notes' => $record?->notes,
                ];
            })
            ->schema(fn (array $arguments) => [
                DatePicker::make('distributed_on')->label('Date')->maxDate(today())->required(),
                Toggle::make('skip')
                    ->label('Skip this family')
                    ->helperText('Away or not receiving eggs this time. Saved as 0 eggs.')
                    ->live(),
                TextInput::make('quantity')
                    ->label('Total eggs')
                    ->helperText(fn () => 'In stock: '.EggDistribution::available(self::record($arguments)).' eggs.')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->suffix('eggs')
                    ->required(fn (Get $get) => ! $get('skip'))
                    ->hidden(fn (Get $get) => (bool) $get('skip'))
                    ->rules([fn (): \Closure => EggDistributionForm::stockRule(self::record($arguments))]),
                Textarea::make('notes')->label(fn (Get $get) => $get('skip') ? 'Reason (optional)' : 'Notes')->rows(2)->maxLength(500),
            ])
            ->extraModalFooterActions(fn (array $arguments) => self::record($arguments) ? [
                Action::make('removeEggs')
                    ->label('Remove record')
                    ->color('danger')
                    ->arguments($arguments)
                    ->requiresConfirmation()
                    ->modalHeading('Remove this record?')
                    ->modalDescription('The family goes back to "Not yet" in this batch, and the eggs return to the stock.')
                    ->cancelParentActions()
                    ->action(function (array $arguments) {
                        abort_unless(self::isAdmin(), 403);

                        self::record($arguments)?->delete();
                        Notification::make()->title('Record removed')->success()->send();
                    }),
            ] : [])
            ->action(function (array $arguments, array $data) {
                abort_unless(self::isAdmin(), 403);

                $batch = self::batch($arguments);
                $member = self::member($arguments);
                $data = EggDistributionForm::withQuantity($data);

                // One record per batch, even when two admins tap at the same moment.
                [$record, $received] = DB::transaction(function () use ($batch, $member, $data) {
                    EggBatch::whereKey($batch->id)->lockForUpdate()->first();
                    $record = EggDistribution::inBatchFor($batch->id, $member->id);
                    $before = (int) $record?->quantity;

                    $record
                        ? $record->update($data)
                        : $record = EggDistribution::create($data + ['user_id' => $member->id, 'egg_batch_id' => $batch->id, 'created_by_id' => auth()->id()]);

                    // The family hears about it when it goes from nothing (or a skip) to eggs.
                    return [$record, $before === 0 && $record->quantity > 0];
                });

                if ($received) {
                    $member->notify(new EggsReceived($record));
                }

                Notification::make()
                    ->title($member->display_name.': '.($record->isSkipped() ? 'skipped' : $record->quantity.' eggs'))
                    ->success()
                    ->send();
            });
    }
}
