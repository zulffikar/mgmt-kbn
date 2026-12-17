<?php

namespace App\Filament\Resources\Tasks\Schemas;

use App\Models\Task;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class TaskForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->required()->maxLength(120)->unique(ignoreRecord: true),
                TextInput::make('sort')->label('Order')->numeric()->integer()->default(fn () => (int) Task::max('sort') + 1)->required(),
                Toggle::make('is_required')
                    ->label('Required')
                    ->helperText('A report cannot be saved without this task. Leave off for tasks that may be skipped, such as watering when it rains.'),
                Toggle::make('is_active')
                    ->label('Active')
                    ->helperText('Active tasks appear on every new shift report. Turn off instead of deleting: old reports keep their history.')
                    ->default(true),
            ]);
    }
}
