<?php

namespace App\Filament\Resources\EggDistributions\Pages;

use App\Filament\Resources\EggDistributions\EggDistributionResource;
use App\Filament\Resources\EggDistributions\Schemas\EggDistributionForm;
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

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return EggDistributionForm::withQuantity($data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
