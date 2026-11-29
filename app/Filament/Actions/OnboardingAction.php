<?php

namespace App\Filament\Actions;

use App\Models\User;
use App\Notifications\EmailCheck;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Hash;

/**
 * The pop-up every member sees on their first visit: a real email address, their own password,
 * and whether to receive emails. "Later" closes it for this login; it comes back next time.
 */
class OnboardingAction
{
    public static function isDue(?User $user): bool
    {
        return $user !== null && ! $user->isOnboarded();
    }

    public static function make(): Action
    {
        return Action::make('onboarding')
            ->modalHeading('Welcome! Set up your account')
            ->modalDescription('One minute. Use your real email so you receive your schedule, reminders, and swap requests, and choose your own password.')
            ->modalIcon('heroicon-o-user-circle')
            ->modalWidth('md')
            ->closeModalByClickingAway(false)
            ->closeModalByEscaping(false)
            ->modalSubmitActionLabel('Save')
            ->modalCancelActionLabel('Later')
            ->fillForm(fn () => [
                'email' => self::isPlaceholder(auth()->user()->email) ? null : auth()->user()->email,
                'email_notifications' => true,
            ])
            ->schema([
                TextInput::make('email')
                    ->label('Your email address')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(table: User::class, ignorable: auth()->user())
                    ->rules([
                        fn (): Closure => function (string $attribute, $value, Closure $fail) {
                            if (self::isPlaceholder((string) $value)) {
                                $fail('Use your real email address, not a @'.config('kebun.placeholder_email_domain').' placeholder.');
                            }
                        },
                    ]),
                TextInput::make('password')
                    ->label('New password')
                    ->password()
                    ->revealable()
                    ->required()
                    ->minLength(8)
                    ->same('password_confirmation')
                    ->rules([
                        fn (): Closure => function (string $attribute, $value, Closure $fail) {
                            if (Hash::check((string) $value, auth()->user()->password)) {
                                $fail('Choose a password different from your current one.');
                            }
                        },
                    ]),
                TextInput::make('password_confirmation')
                    ->label('Confirm new password')
                    ->password()
                    ->revealable()
                    ->required()
                    ->dehydrated(false),
                Toggle::make('email_notifications')
                    ->label('Send me emails')
                    ->helperText('Schedule, reminders, swap requests, and eggs recorded for your family. You can change this later on your Profile page.')
                    ->default(true),
            ])
            ->action(function (array $data) {
                $user = auth()->user();
                $user->update([
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'email_notifications' => (bool) $data['email_notifications'],
                    'onboarded_at' => now(),
                ]);

                // Keep this device signed in after the password change (the session stores a hash of it).
                session()->put(['password_hash_'.Filament::getAuthGuard() => $user->getAuthPassword()]);

                if ($user->email_notifications) {
                    $user->notify(new EmailCheck);
                }

                Notification::make()
                    ->title('Account set up')
                    ->body($user->email_notifications ? "A test email is on its way to {$user->email}." : 'Emails are off; the bell in the app still works.')
                    ->success()
                    ->send();
            });
    }

    private static function isPlaceholder(string $email): bool
    {
        $domain = strtolower(trim((string) config('kebun.placeholder_email_domain')));

        return $domain !== '' && str_ends_with(strtolower($email), '@'.$domain);
    }
}
