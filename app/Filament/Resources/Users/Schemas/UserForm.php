<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Filament\Forms\AvailabilityFields;
use App\Filament\Forms\SecondEmailInput;
use App\Models\User;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Member')
                    ->description('One member per family. Members log in with this email and receive reminders and swap requests here.')
                    ->schema([
                        TextInput::make('name')->required()->maxLength(80),
                        TextInput::make('email')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                        SecondEmailInput::make(),
                        TextInput::make('password')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->required(fn (string $operation) => $operation === 'create')
                            ->dehydrated(fn (?string $state) => filled($state))
                            ->helperText(fn (string $operation) => $operation === 'edit' ? 'Leave empty to keep the current password.' : null),
                    ]),
                AvailabilityFields::make(),
                Section::make('Access')
                    ->schema([
                        Toggle::make('is_admin')
                            ->label('Admin')
                            ->helperText('Admins manage schedules, eggs, tasks, settings, and members. Admins also have shifts like everyone else.')
                            ->dehydrated(false)
                            ->rules([self::keepAnAdmin('remove admin access from')]),
                        Toggle::make('on_schedule')
                            ->label('On the duty schedule')
                            ->helperText('Off for someone who never gets daily shifts, such as an admin who only manages. They are left out of newly generated schedules and cannot be asked to swap.')
                            ->default(true),
                        Toggle::make('is_active')
                            ->label('Active')
                            ->helperText('Inactive members cannot log in and are left out of new schedules and egg splits. Their past shifts and reports stay.')
                            ->default(true)
                            ->rules([self::keepAnAdmin('deactivate')]),
                    ]),
            ]);
    }

    /**
     * Nobody may remove their own admin access or deactivate themselves. Since only
     * an active admin can edit members, at least one active admin always remains.
     */
    private static function keepAnAdmin(string $what): Closure
    {
        return fn (?User $record): Closure => function (string $attribute, $value, Closure $fail) use ($record, $what) {
            if ($value || ! $record) {
                return;
            }

            if ($record->is(auth()->user())) {
                $fail("You cannot {$what} yourself. Ask another admin.");
            }
        };
    }
}
