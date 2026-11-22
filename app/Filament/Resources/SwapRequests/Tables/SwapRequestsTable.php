<?php

namespace App\Filament\Resources\SwapRequests\Tables;

use App\Enums\SwapStatus;
use App\Models\SwapRequest;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use RuntimeException;

class SwapRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('request')
                    ->label('Request')
                    ->state(fn (SwapRequest $record) => $record->summary())
                    ->wrap()
                    ->description(fn (SwapRequest $record) => $record->message ? "“{$record->message}”" : null),
                TextColumn::make('requester.display_name')->label('From'),
                TextColumn::make('recipient.display_name')->label('To'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (SwapStatus $state) => match ($state) {
                        SwapStatus::Accepted => 'success',
                        SwapStatus::Pending => 'warning',
                        SwapStatus::Declined => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')->label('Sent')->since(),
            ])
            ->filters([
                SelectFilter::make('status')->options(SwapStatus::class)->default(SwapStatus::Pending->value),
            ])
            ->recordActions([
                self::respond('accept', 'Accept', Heroicon::OutlinedCheckCircle, 'success', 'The schedule changes right away.', fn (SwapRequest $r) => $r->accept()),
                self::respond('decline', 'Decline', Heroicon::OutlinedXCircle, 'danger', null, fn (SwapRequest $r) => $r->decline()),
                Action::make('cancel')
                    ->label('Cancel request')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (SwapRequest $r) => $r->status === SwapStatus::Pending && $r->requester_id === auth()->id())
                    ->action(fn (SwapRequest $r) => self::run(fn () => $r->cancel(), 'Request cancelled')),
            ]);
    }

    private static function respond(string $name, string $label, Heroicon $icon, string $color, ?string $description, \Closure $do): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->requiresConfirmation()
            ->modalDescription(fn (SwapRequest $r) => $r->summary().($description ? ". {$description}" : ''))
            ->visible(fn (SwapRequest $r) => $r->status === SwapStatus::Pending && $r->recipient_id === auth()->id())
            ->action(fn (SwapRequest $r) => self::run(fn () => $do($r), $label === 'Accept' ? 'Swap accepted' : 'Request declined'));
    }

    private static function run(\Closure $do, string $success): void
    {
        try {
            $do();
        } catch (RuntimeException $e) {
            Notification::make()->title('Not possible')->body($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title($success)->success()->send();
    }
}
