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

    protected int|array|null $columns = ['default' => 3];

    protected function getStats(): array
    {
        $month = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];

        $collectedToday = ShiftReport::whereHas('shift', fn ($q) => $q->whereDate('date', today()))->sum('eggs_collected');
        $collectedThisMonth = ShiftReport::whereHas('shift', fn ($q) => $q->whereBetween('date', $month))->sum('eggs_collected');
        $stock = EggDistribution::stock();
        $adjusted = (int) EggAdjustment::sum('quantity');
        $myTotal = EggDistribution::where('user_id', auth()->id())->sum('quantity');

        // Three small tiles in one row; the family total comes first, the one number most members come for.
        return [
            Stat::make('Your family', $myTotal)
                ->description('all time'),
            Stat::make('In stock', $stock)
                ->description($adjusted === 0 ? 'eggs' : ($adjusted > 0 ? '+' : '').$adjusted.' adjusted')
                ->color('warning'),
            Stat::make('Today', $collectedToday)
                ->description($collectedThisMonth.' this month'),
        ];
    }
}
