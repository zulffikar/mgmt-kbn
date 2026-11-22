<?php

namespace App\Filament\Resources\EggDistributions\Pages;

use App\Filament\Resources\EggDistributions\EggDistributionResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewEggDistribution extends ViewRecord
{
    protected static string $resource = EggDistributionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
