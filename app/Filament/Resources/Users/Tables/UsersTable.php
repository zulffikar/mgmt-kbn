<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->modifyQueryUsing(fn (Builder $query) => $query->with('roles'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->formatStateUsing(fn (string $state, User $record) => $record->display_name)
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('email')->searchable()->copyable(),
                TextColumn::make('role')
                    ->state(fn (User $record) => $record->isAdmin() ? 'Admin' : 'Member')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Admin' ? 'warning' : 'gray'),
                IconColumn::make('on_schedule')->label('On schedule')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Active')->default(true),
            ])
            ->recordActions([EditAction::make()]);
    }
}
