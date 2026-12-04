<?php

namespace App\Filament\Resources\EggDistributions\Pages;

use App\Filament\Actions\AdjustEggStockAction;
use App\Filament\Actions\StartEggBatchAction;
use App\Filament\Exports\EggDistributionExporter;
use App\Filament\Resources\EggDistributions\EggDistributionResource;
use App\Filament\Widgets\EggAdjustmentsList;
use App\Filament\Widgets\EggBatches;
use App\Filament\Widgets\EggStockOverview;
use Filament\Actions\CreateAction;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Schema;

class ListEggDistributions extends ListRecords
{
    protected static string $resource = EggDistributionResource::class;

    protected ?string $heading = 'Eggs';

    public function getTitle(): string
    {
        return 'Eggs';
    }

    /** The record-by-record history is not shown: the batch list below says who got what. */
    public function content(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    protected function getHeaderWidgets(): array
    {
        return [EggStockOverview::class];
    }

    protected function getFooterWidgets(): array
    {
        return [EggBatches::class, EggAdjustmentsList::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            StartEggBatchAction::make(),
            AdjustEggStockAction::make(),
            ExportAction::make()
                ->exporter(EggDistributionExporter::class)
                ->formats([ExportFormat::Xlsx])
                ->columnMapping(false)
                ->label('Export to Excel')
                ->color('gray')
                ->visible(fn () => auth()->user()?->isAdmin()),
            CreateAction::make()->label('Distribute eggs'),
        ];
    }
}
