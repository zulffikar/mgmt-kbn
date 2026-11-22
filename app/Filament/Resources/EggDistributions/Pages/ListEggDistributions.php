<?php

namespace App\Filament\Resources\EggDistributions\Pages;

use App\Filament\Resources\EggDistributions\EggDistributionResource;
use App\Filament\Widgets\EggStockOverview;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEggDistributions extends ListRecords
{
    protected static string $resource = EggDistributionResource::class;

    protected ?string $heading = 'Eggs';

    public function getTitle(): string
    {
        return 'Eggs';
    }

    protected function getHeaderWidgets(): array
    {
        return [EggStockOverview::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Distribute eggs'),
        ];
    }
}
