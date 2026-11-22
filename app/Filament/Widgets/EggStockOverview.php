<?php

namespace App\Filament\Widgets;

use App\Models\EggDistribution;
use App\Models\EggDistributionItem;
use App\Models\ShiftReport;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class EggStockOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $month = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];

        $collectedToday = ShiftReport::whereHas('shift', fn ($q) => $q->whereDate('date', today()))->sum('eggs_collected');
        $collectedThisMonth = ShiftReport::whereHas('shift', fn ($q) => $q->whereBetween('date', $month))->sum('eggs_collected');
        $stock = EggDistribution::stock();
        $families = User::where('is_active', true)->count();
        $myTotal = EggDistributionItem::where('user_id', auth()->id())->sum('quantity');

        return [
            Stat::make('Eggs in stock', $stock)
                ->description(match (true) {
                    $families === 0 => null,
                    $stock < $families => 'Not enough for '.$families.' families yet',
                    default => 'Equal split now: '.intdiv($stock, $families).' per family',
                })
                ->color('warning'),
            Stat::make('Collected today', $collectedToday)
                ->description($collectedThisMonth.' this month'),
            Stat::make('Your family received', $myTotal)
                ->description('All time'),
        ];
    }
}
