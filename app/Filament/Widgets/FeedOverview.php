<?php

namespace App\Filament\Widgets;

use App\Models\FeedPurchase;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** The feed in use now and how long a lot usually lasts. Costs are for admins only. */
class FeedOverview extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected function getColumns(): int|array|null
    {
        return ['default' => auth()->user()?->isAdmin() ? 3 : 2];
    }

    private function number(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }

    protected function getStats(): array
    {
        $admin = (bool) auth()->user()?->isAdmin();
        $summary = FeedPurchase::summary();
        $forecast = FeedPurchase::forecast();
        $running = FeedPurchase::running()->first();

        $now = Stat::make('In use now', $running ? 'Day '.$running->daysUsed() : 'None')
            ->description(match (true) {
                $forecast === null && $running !== null => 'estimate after the first lot',
                $forecast === null => 'no feed opened',
                $forecast['daysLeft'] > 0 => 'about '.$forecast['daysLeft'].' days left',
                default => 'about to run out',
            })
            ->color($forecast && $forecast['daysLeft'] <= FeedPurchase::warnDays() ? 'danger' : null);

        $average = Stat::make('Lasts on average', $summary['avgDays'] === null ? '—' : $this->number($summary['avgDays']).' days')
            ->description($summary['lots'].' finished '.($summary['lots'] === 1 ? 'lot' : 'lots'));

        if (! $admin) {
            return [$now, $average];
        }

        return [
            $now,
            $average->description($summary['kgPerDay'] === null ? $summary['lots'].' finished' : $this->number($summary['kgPerDay']).' kg a day'),
            Stat::make('Cost per day', $summary['costPerDay'] === null ? '—' : FeedPurchase::rupiah($summary['costPerDay']))
                ->description(match (true) {
                    $summary['costPerDay'] === null => 'no price yet',
                    $summary['costPerEgg'] === null => 'no eggs counted yet',
                    default => FeedPurchase::rupiah($summary['costPerEgg']).' per egg',
                }),
        ];
    }
}
