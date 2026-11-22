<?php

namespace App\Filament\Resources\SwapRequests\Pages;

use App\Filament\Resources\SwapRequests\SwapRequestResource;
use App\Models\Shift;
use App\Models\SwapRequest;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use RuntimeException;

class ListSwapRequests extends ListRecords
{
    protected static string $resource = SwapRequestResource::class;

    protected ?string $heading = 'Swaps';

    public function getTitle(): string
    {
        return 'Swaps';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('request')
                ->label('Request a swap')
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->modalSubmitActionLabel('Send request')
                ->modalDescription('The other member is notified by email and in the app. Nothing changes until they accept.')
                ->schema([
                    Select::make('shift_id')
                        ->label('Your shift')
                        ->options(fn () => self::shiftOptions(auth()->id()))
                        ->required(),
                    Select::make('recipient_id')
                        ->label('Ask')
                        ->options(fn () => User::where('is_active', true)->whereKeyNot(auth()->id())->orderBy('name')->get()->pluck('display_name', 'id'))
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
                ->action(function (array $data) {
                    try {
                        SwapRequest::ask(
                            auth()->user(),
                            Shift::findOrFail($data['shift_id']),
                            User::findOrFail($data['recipient_id']),
                            $data['in_return_id'] ? Shift::findOrFail($data['in_return_id']) : null,
                            $data['message'] ?? null,
                        );
                    } catch (RuntimeException $e) {
                        Notification::make()->title('Request not sent')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Request sent')->success()->send();
                }),
        ];
    }

    /** @return array<int, string> upcoming shifts of a member that can still be swapped */
    private static function shiftOptions(int $userId): array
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
