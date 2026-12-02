<?php

namespace App\Filament\Forms;

use App\Models\User;
use Closure;
use Filament\Forms\Components\TextInput;

/** The optional second email of a member: it gets the same emails, and must be real and different from the first. */
class SecondEmailInput
{
    public static function make(): TextInput
    {
        return TextInput::make('second_email')
            ->label('Second email (optional)')
            ->helperText('Reminders and other emails are also sent here, for example to a spouse. Leave empty if not needed. It is not used to log in.')
            ->email()
            ->maxLength(255)
            ->different('email')
            ->rules([
                fn (): Closure => function (string $attribute, $value, Closure $fail) {
                    if (User::isPlaceholderEmail((string) $value)) {
                        $fail('Use a real email address, not a @'.config('kebun.placeholder_email_domain').' placeholder.');
                    }
                },
            ]);
    }
}
