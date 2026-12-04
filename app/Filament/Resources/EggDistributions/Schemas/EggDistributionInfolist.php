<?php

namespace App\Filament\Resources\EggDistributions\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class EggDistributionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('distributed_on')->label('Date')->date('l, j F Y'),
                TextEntry::make('user.display_name')->label('Family')->weight('bold'),
                TextEntry::make('batch.number')->label('Batch')->formatStateUsing(fn ($state) => $state ? 'Batch '.$state : '—'),
                TextEntry::make('quantity')->label('Total eggs')->formatStateUsing(fn (int $state) => $state === 0 ? 'Skipped (no eggs this time)' : $state.' eggs'),
                TextEntry::make('createdBy.display_name')->label('Recorded by'),
                TextEntry::make('notes')->placeholder('—'),
            ])
            ->columns(['default' => 2]);
    }
}
