<?php

namespace App\Filament\Widgets;

use App\Models\EggAdjustment;
use App\Models\EggDistribution;
use App\Models\ShiftReport;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class EggStockOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    protected function getStats(): array
    {
        $month = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];

        $collectedToday = ShiftReport::whereHas('shift', fn ($q) => $q->whereDate('date', today()))->sum('eggs_collected');
        $collectedThisMonth = ShiftReport::whereHas('shift', fn ($q) => $q->whereBetween('date', $month))->sum('eggs_collected');
        $stock = EggDistribution::stock();
        $adjusted = (int) EggAdjustment::sum('quantity');
        $myTotal = EggDistribution::where('user_id', auth()->id())->sum('quantity');

        // The family total comes first: it is the one number most members come for.
        return [
            Stat::make('Your family received', $myTotal)
                ->description('All time'),
            Stat::make('Eggs in stock', $stock)
                ->description($adjusted === 0 ? 'Collected minus given out' : 'Includes '.($adjusted > 0 ? '+' : '').$adjusted.' from adjustments')
                ->color('warning'),
            Stat::make('Collected today', $collectedToday)
                ->description($collectedThisMonth.' this month'),
        ];
    }
}
