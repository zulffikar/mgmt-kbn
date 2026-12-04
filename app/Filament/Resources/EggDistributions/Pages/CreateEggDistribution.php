<?php

namespace App\Filament\Resources\EggDistributions\Pages;

use App\Filament\Resources\EggDistributions\EggDistributionResource;
use App\Filament\Resources\EggDistributions\Schemas\EggDistributionForm;
use App\Models\EggBatch;
use App\Notifications\EggsReceived;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateEggDistribution extends CreateRecord
{
    protected static string $resource = EggDistributionResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Distribute eggs';
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Distribute');
    }

    protected function afterCreate(): void
    {
        // A skipped family is not told it received anything.
        if (! $this->record->isSkipped()) {
            $this->record->user->notify(new EggsReceived($this->record));
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = EggDistributionForm::withQuantity($data);
        $data['created_by_id'] = auth()->id();
        $data['egg_batch_id'] ??= EggBatch::currentOrStart()->id;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
