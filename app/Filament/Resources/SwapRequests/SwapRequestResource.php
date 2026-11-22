<?php

namespace App\Filament\Resources\SwapRequests;

use App\Filament\Resources\SwapRequests\Pages\ListSwapRequests;
use App\Filament\Resources\SwapRequests\Tables\SwapRequestsTable;
use App\Models\SwapRequest;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SwapRequestResource extends Resource
{
    protected static ?string $model = SwapRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?string $navigationLabel = 'Swaps';

    protected static ?string $modelLabel = 'swap request';

    protected static ?int $navigationSort = 4;

    /** Members see requests they sent or received; admins see all. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['requester', 'recipient', 'requesterShift', 'recipientShift'])
            ->when(! auth()->user()?->isAdmin(), fn (Builder $query) => $query
                ->where(fn (Builder $q) => $q->where('requester_id', auth()->id())->orWhere('recipient_id', auth()->id())));
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = SwapRequest::pending()->where('recipient_id', auth()->id())->count();

        return $waiting ?: null;
    }

    public static function table(Table $table): Table
    {
        return SwapRequestsTable::configure($table);
    }

    public static function getPages(): array
    {
        return ['index' => ListSwapRequests::route('/')];
    }
}
