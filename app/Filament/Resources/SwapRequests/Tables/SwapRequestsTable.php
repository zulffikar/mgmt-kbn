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
            // Requests waiting for my answer come first, like an inbox.
            ->defaultSort(fn ($query) => $query
                ->orderByRaw('(recipient_id = ? and status = ?) desc', [auth()->id(), SwapStatus::Pending->value])
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('request')
                    ->label('Request')
                    ->state(fn (SwapRequest $record) => self::headline($record))
                    ->weight('bold')
                    ->wrap()
                    ->description(fn (SwapRequest $record) => self::detail($record)),
                TextColumn::make('requester.display_name')->label('From')->visible(fn () => auth()->user()?->isAdmin()),
                TextColumn::make('recipient.display_name')->label('To')->visible(fn () => auth()->user()?->isAdmin()),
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

    /** Reads from the viewer's side: "Pak Hernu asks you to take …", "You asked Pak Ferandy …". */
    private static function headline(SwapRequest $r): string
    {
        return match (true) {
            $r->recipient_id === auth()->id() => "{$r->requester->display_name} asks you to take {$r->requesterShift->label()}",
            $r->requester_id === auth()->id() => "You asked {$r->recipient->display_name} to take {$r->requesterShift->label()}",
            default => $r->summary(),
        };
    }

    private static function detail(SwapRequest $r): ?string
    {
        $mine = $r->recipient_id === auth()->id() || $r->requester_id === auth()->id();
        $parts = [];

        if ($mine && $r->recipientShift) {
            // recipientShift belongs to the recipient and goes to the requester.
            $parts[] = $r->recipient_id === auth()->id()
                ? "In return {$r->requester->display_name} takes your {$r->recipientShift->label()}"
                : "In return you take {$r->recipientShift->label()}";
        } elseif ($mine) {
            $parts[] = 'No shift in return';
        }
        if ($r->message) {
            $parts[] = "“{$r->message}”";
        }

        return $parts ? implode(' · ', $parts) : null;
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
