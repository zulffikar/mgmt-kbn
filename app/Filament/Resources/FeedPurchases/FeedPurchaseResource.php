<?php

namespace App\Filament\Resources\FeedPurchases;

use App\Filament\Resources\FeedPurchases\Pages\CreateFeedPurchase;
use App\Filament\Resources\FeedPurchases\Pages\EditFeedPurchase;
use App\Filament\Resources\FeedPurchases\Pages\ListFeedPurchases;
use App\Filament\Resources\FeedPurchases\Schemas\FeedPurchaseForm;
use App\Filament\Resources\FeedPurchases\Tables\FeedPurchasesTable;
use App\Models\FeedPurchase;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/** Chicken feed purchases and how long each lasted. Everyone sees the durations; only admins see amounts and costs. */
class FeedPurchaseResource extends Resource
{
    protected static ?string $model = FeedPurchase::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $navigationLabel = 'Feed';

    protected static ?string $modelLabel = 'feed purchase';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return FeedPurchaseForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FeedPurchasesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFeedPurchases::route('/'),
            'create' => CreateFeedPurchase::route('/create'),
            'edit' => EditFeedPurchase::route('/{record}/edit'),
        ];
    }
}
