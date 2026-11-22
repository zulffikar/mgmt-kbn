<?php

namespace App\Filament\Resources\EggDistributions\Pages;

use App\Filament\Resources\EggDistributions\EggDistributionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEggDistribution extends EditRecord
{
    protected static string $resource = EggDistributionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
