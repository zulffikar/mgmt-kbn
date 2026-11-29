<?php

namespace App\Filament\Resources\SwapRequests\Pages;

use App\Filament\Actions\RequestSwapAction;
use App\Filament\Resources\SwapRequests\SwapRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListSwapRequests extends ListRecords
{
    protected static string $resource = SwapRequestResource::class;

    protected ?string $heading = 'Swaps';

    public function getTitle(): string
    {
        return 'Swaps';
    }

    protected function getHeaderActions(): array
    {
        return [RequestSwapAction::make()];
    }
}
