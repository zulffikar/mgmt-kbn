<?php

namespace App\Filament\Resources\FeedPurchases\Schemas;

use App\Models\FeedPurchase;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class FeedPurchaseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('purchased_on')->label('Bought on')->default(today())->maxDate(today())->required(),
                TextInput::make('quantity_kg')->label('Amount')->numeric()->minValue(0.1)->maxValue(100000)->suffix('kg')->required(),
                TextInput::make('price')->label('Total price')->numeric()->integer()->minValue(0)->prefix('Rp')->helperText('Optional. Used for the cost per day and per egg, which only admins see.'),
                Textarea::make('notes')->rows(2)->maxLength(500)->placeholder('Optional, for example the brand or where it was bought'),
                // Corrections only: normally the Start using and Mark finished buttons set these.
                DatePicker::make('started_on')->label('First used on')->maxDate(today())->visibleOn('edit')
                    ->required(fn (Get $get) => filled($get('finished_on')))
                    ->afterOrEqual('purchased_on')
                    ->rules([
                        fn (?FeedPurchase $record, Get $get): Closure => function (string $attribute, $value, Closure $fail) use ($record, $get) {
                            $otherRunning = FeedPurchase::running()->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists();
                            if ($value && blank($get('finished_on')) && $otherRunning) {
                                $fail('Another lot is still in use. Mark it finished first.');
                            }
                        },
                    ]),
                DatePicker::make('finished_on')->label('Finished on')->maxDate(today())->visibleOn('edit')->afterOrEqual('started_on'),
            ]);
    }
}
