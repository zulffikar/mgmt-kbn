<?php

namespace App\Filament\Resources\FeedPurchases\Pages;

use App\Filament\Resources\FeedPurchases\FeedPurchaseResource;
use App\Filament\Widgets\FeedOverview;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFeedPurchases extends ListRecords
{
    protected static string $resource = FeedPurchaseResource::class;

    protected ?string $heading = 'Chicken feed';

    public function getTitle(): string
    {
        return 'Chicken feed';
    }

    protected function getHeaderWidgets(): array
    {
        return [FeedOverview::class];
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Record purchase')];
    }
}
