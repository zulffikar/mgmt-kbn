<?php

namespace App\Filament\Resources\FeedPurchases\Pages;

use App\Filament\Resources\FeedPurchases\FeedPurchaseResource;
use Filament\Resources\Pages\CreateRecord;

class CreateFeedPurchase extends CreateRecord
{
    protected static string $resource = FeedPurchaseResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Record purchase';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by_id'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
