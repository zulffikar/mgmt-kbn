<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\ShiftPreference;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * One line per member, like the Schedule: initials, name with the email under it, and badges only
 * when they matter. Tapping a row opens the member. Active / Inactive are tabs on the page.
 */
class UsersTable
{
    /** Soft avatar colors, picked by member id so a family keeps its color. */
    private const AVATAR_COLORS = ['#bbf7d0', '#fde68a', '#bfdbfe', '#fecaca', '#ddd6fe', '#fed7aa'];

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('roles'))
            ->defaultSort('name')
            ->paginated(false)
            ->recordUrl(fn (User $record) => UserResource::getUrl('edit', ['record' => $record]))
            ->columns([
                Split::make([
                    TextColumn::make('initials')
                        ->state(fn (User $record) => mb_strtoupper(mb_substr($record->name, 0, 2)))
                        ->size(TextSize::Small)
                        ->weight(FontWeight::SemiBold)
                        ->alignCenter()
                        ->extraAttributes(fn (User $record) => [
                            'class' => 'kbn-avatar',
                            'style' => 'background: '.self::AVATAR_COLORS[$record->id % count(self::AVATAR_COLORS)],
                        ])
                        ->grow(false),
                    Stack::make([
                        TextColumn::make('name')
                            ->formatStateUsing(fn (string $state, User $record) => $record->display_name)
                            ->weight(FontWeight::Medium)
                            ->searchable(),
                        TextColumn::make('email')
                            ->size(TextSize::ExtraSmall)
                            ->color('gray')
                            ->searchable(),
                    ]),
                    TextColumn::make('badges')
                        ->state(fn (User $record) => self::badges($record))
                        ->badge()
                        ->color(fn (string $state) => match (true) {
                            $state === 'Admin' => 'warning',
                            str_starts_with($state, 'Away') => 'danger',
                            str_ends_with($state, 'only') => 'info',
                            default => 'gray',
                        })
                        ->alignEnd()
                        ->extraAttributes(['class' => 'kbn-badges'])
                        ->grow(false),
                ]),
            ]);
    }

    /** @return array<string> only what is worth noticing; an ordinary member has none */
    public static function badges(User $record): array
    {
        return array_values(array_filter([
            $record->isAdmin() ? 'Admin' : null,
            ! $record->on_schedule ? 'No shifts' : null,
            $record->on_schedule && $record->shift_preference !== ShiftPreference::Any ? $record->shift_preference->getLabel() : null,
            $record->awayLabel(),
            $record->hasPlaceholderEmail() ? 'No real email' : null,
        ]));
    }
}
