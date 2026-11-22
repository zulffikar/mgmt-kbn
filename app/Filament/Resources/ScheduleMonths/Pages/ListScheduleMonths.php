<?php

namespace App\Filament\Resources\ScheduleMonths\Pages;

use App\Filament\Resources\ScheduleMonths\ScheduleMonthResource;
use App\Models\ScheduleMonth;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

class ListScheduleMonths extends ListRecords
{
    protected static string $resource = ScheduleMonthResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate')
                ->label('Generate schedule')
                ->icon(Heroicon::OutlinedSparkles)
                ->modalSubmitActionLabel('Generate')
                ->modalDescription('Creates a draft with fair Morning and Evening shifts for every active member. Members only see it after you publish it.')
                ->schema([
                    Select::make('month')
                        ->options(fn () => collect(range(0, 3))
                            ->map(fn (int $i) => now()->startOfMonth()->addMonthsNoOverflow($i))
                            ->reject(fn (Carbon $month) => ScheduleMonth::whereDate('month', $month)->exists())
                            ->mapWithKeys(fn (Carbon $month) => [$month->toDateString() => $month->format('F Y')]))
                        ->default(now()->startOfMonth()->addMonthNoOverflow()->toDateString())
                        ->helperText('Months that already have a schedule are not listed; use Regenerate on a draft instead.')
                        ->required(),
                ])
                ->action(fn (array $data) => ScheduleMonthResource::generate(Carbon::parse($data['month']))),
        ];
    }
}
