<?php

namespace App\Filament\Resources\EggDistributions;

use App\Filament\Resources\EggDistributions\Pages\CreateEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\EditEggDistribution;
use App\Filament\Resources\EggDistributions\Pages\ListEggDistributions;
use App\Filament\Resources\EggDistributions\Pages\ViewEggDistribution;
use App\Filament\Resources\EggDistributions\Schemas\EggDistributionForm;
use App\Filament\Resources\EggDistributions\Schemas\EggDistributionInfolist;
use App\Filament\Resources\EggDistributions\Tables\EggDistributionsTable;
use App\Models\EggDistribution;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class EggDistributionResource extends Resource
{
    protected static ?string $model = EggDistribution::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?string $navigationLabel = 'Eggs';

    protected static ?string $modelLabel = 'egg distribution';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return EggDistributionForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return EggDistributionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EggDistributionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEggDistributions::route('/'),
            'create' => CreateEggDistribution::route('/create'),
            'view' => ViewEggDistribution::route('/{record}'),
            'edit' => EditEggDistribution::route('/{record}/edit'),
        ];
    }
}
