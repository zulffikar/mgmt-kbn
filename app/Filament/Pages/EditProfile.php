<?php

namespace App\Filament\Pages;

use App\Filament\Forms\AvailabilityFields;
use App\Filament\Forms\SecondEmailInput;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

/** The profile page with the email on/off switch added. */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getNameFormComponent(),
                $this->getEmailFormComponent(),
                SecondEmailInput::make(),
                Toggle::make('email_notifications')
                    ->label('Send me emails')
                    ->helperText('Monthly schedule, shift reminders, swap requests, and eggs recorded for your family. The bell in the app always keeps working.'),
                AvailabilityFields::make(),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }
}
