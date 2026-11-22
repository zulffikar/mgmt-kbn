<?php

namespace App\Filament\Resources\ScheduleMonths\Tables;

use App\Enums\ScheduleStatus;
use App\Filament\Resources\ScheduleMonths\ScheduleMonthResource;
use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\ScheduleMonth;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ScheduleMonthsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->defaultSort('month', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->withCount('shifts'))
            ->columns([
                TextColumn::make('month')
                    ->date('F Y')
                    ->weight('bold'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (ScheduleStatus $state) => $state === ScheduleStatus::Published ? 'success' : 'gray'),
                TextColumn::make('shifts_count')
                    ->label('Shifts'),
                TextColumn::make('published_at')
                    ->dateTime('j M Y H:i')
                    ->placeholder('—'),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->color('gray')
                    ->url(fn (ScheduleMonth $record) => ShiftResource::getUrl('index', [
                        'filters' => ['schedule_month_id' => ['value' => $record->id]],
                    ])),
                Action::make('publish')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->requiresConfirmation()
                    ->modalDescription('Members will be able to see this month\'s schedule.')
                    ->visible(fn (ScheduleMonth $record) => $record->status === ScheduleStatus::Draft)
                    ->action(fn (ScheduleMonth $record) => $record->update([
                        'status' => ScheduleStatus::Published,
                        'published_at' => now(),
                    ])),
                Action::make('regenerate')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('Replaces every shift in this draft with a newly generated set. Manual changes will be lost.')
                    ->visible(fn (ScheduleMonth $record) => $record->status === ScheduleStatus::Draft)
                    ->action(fn (ScheduleMonth $record) => ScheduleMonthResource::generate($record->month)),
                DeleteAction::make()
                    ->visible(fn (ScheduleMonth $record) => $record->status === ScheduleStatus::Draft),
                Action::make('unpublish')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('Members will no longer see this month\'s schedule until it is published again.')
                    ->visible(fn (ScheduleMonth $record) => $record->status === ScheduleStatus::Published)
                    ->action(fn (ScheduleMonth $record) => $record->update([
                        'status' => ScheduleStatus::Draft,
                        'published_at' => null,
                    ])),
            ]);
    }
}
