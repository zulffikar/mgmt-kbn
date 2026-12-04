<?php

namespace App\Filament\Resources\EggDistributions\Schemas;

use App\Models\EggBatch;
use App\Models\EggDistribution;
use App\Models\User;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class EggDistributionForm
{
    /** A skipped family is saved with 0 eggs; the switch itself is not stored. */
    public static function withQuantity(array $data): array
    {
        if ($data['skip'] ?? false) {
            $data['quantity'] = 0;
        }
        unset($data['skip']);

        return $data;
    }

    /** The eggs cannot exceed the stock (plus what the record being edited already holds). */
    public static function stockRule(?EggDistribution $record): Closure
    {
        return function (string $attribute, $value, Closure $fail) use ($record) {
            $available = EggDistribution::available($record);
            if ((int) $value > $available) {
                $fail("Only {$available} eggs are in stock.");
            }
        };
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('distributed_on')
                    ->label('Date')
                    ->default(today())
                    ->maxDate(today())
                    ->required(),
                Select::make('egg_batch_id')
                    ->label('Batch')
                    ->options(fn (?EggDistribution $record) => EggBatch::where('is_archive', false)
                        ->when($record?->egg_batch_id, fn ($query, $id) => $query->orWhereKey($id))
                        ->orderByDesc('number')
                        ->get()
                        ->mapWithKeys(fn (EggBatch $batch) => [$batch->id => $batch->label().' · '.$batch->started_on->format('j M Y')]))
                    ->default(fn () => EggBatch::current()?->id)
                    ->helperText('The running batch is chosen for you.'),
                Select::make('user_id')
                    ->label('Family')
                    ->options(fn (?EggDistribution $record) => User::where('is_active', true)
                        ->when($record, fn ($query) => $query->orWhereKey($record->user_id))
                        ->orderBy('name')
                        ->get()
                        ->pluck('display_name', 'id'))
                    ->required()
                    // A family gets one record per batch: change the existing one instead of adding another.
                    ->rules([
                        fn (Get $get, ?EggDistribution $record): Closure => function (string $attribute, $value, Closure $fail) use ($get, $record) {
                            $batchId = $get('egg_batch_id') ?: EggBatch::current()?->id;

                            if ($existing = EggDistribution::inBatchFor($batchId, (int) $value, $record?->id)) {
                                $fail(User::find($value)?->display_name.' already has a record in '.EggBatch::find($batchId)?->label().' ('
                                    .($existing->isSkipped() ? 'skipped' : $existing->quantity.' eggs').'). Tap the name in the batch list to change it.');
                            }
                        },
                    ]),
                Toggle::make('skip')
                    ->label('Skip this family')
                    ->helperText('Away or not receiving eggs this time. Saved as 0 eggs, so the batch list shows "Skipped" instead of "Not yet".')
                    ->live()
                    ->afterStateHydrated(fn (Toggle $component, ?EggDistribution $record) => $component->state($record?->isSkipped() ?? false)),
                TextInput::make('quantity')
                    ->label('Total eggs')
                    ->default(fn () => EggDistribution::defaultQuantity())
                    ->helperText(fn (?EggDistribution $record) => 'In stock: '.EggDistribution::available($record).' eggs.')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->suffix('eggs')
                    ->required(fn (Get $get) => ! $get('skip'))
                    ->hidden(fn (Get $get) => (bool) $get('skip'))
                    ->rules([fn (?EggDistribution $record): Closure => self::stockRule($record)]),
                Textarea::make('notes')->label(fn (Get $get) => $get('skip') ? 'Reason (optional)' : 'Notes')->rows(2),
            ]);
    }
}
