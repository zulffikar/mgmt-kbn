<?php

namespace App\Filament\Resources\EggDistributions\Schemas;

use App\Models\EggDistribution;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class EggDistributionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Distribution')
                    ->schema([
                        DatePicker::make('distributed_on')
                            ->label('Date')
                            ->default(today())
                            ->maxDate(today())
                            ->required(),
                        Textarea::make('notes')->rows(2),
                    ]),
                Section::make('Eggs per family')
                    ->description(fn (?EggDistribution $record) => 'Available: '.EggDistribution::available($record).' eggs. '
                        .'The equal split is filled in; adjust if needed.')
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->relationship()
                            ->default(fn () => self::splitItems(EggDistribution::stock()))
                            ->hintAction(
                                Action::make('splitEqually')
                                    ->label('Split equally')
                                    ->action(fn (Set $set, ?EggDistribution $record) => $set('items', self::splitItems(EggDistribution::available($record))))
                            )
                            // Two compact cards per row, so ten families fit on a phone screen.
                            ->grid(['default' => 2, 'md' => 3, 'xl' => 5])
                            ->schema([
                                Select::make('user_id')
                                    ->hiddenLabel()
                                    ->placeholder('Member')
                                    ->relationship('user', 'name', fn ($query) => $query->orderBy('name'))
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                    ->required(),
                                TextInput::make('quantity')
                                    ->hiddenLabel()
                                    ->suffix('eggs')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->required()
                                    ->live(onBlur: true),
                            ])
                            ->addActionLabel('Add member')
                            ->reorderable(false)
                            ->minItems(1)
                            ->live()
                            ->rules([
                                fn (?EggDistribution $record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                                    $available = EggDistribution::available($record);
                                    if (self::total($value) > $available) {
                                        $fail("Only {$available} eggs are available.");
                                    }
                                },
                            ]),
                        TextEntry::make('summary')
                            ->hiddenLabel()
                            ->state(function (Get $get, ?EggDistribution $record) {
                                $total = self::total($get('items'));
                                $left = EggDistribution::available($record) - $total;

                                return "Total: {$total} eggs · Left in stock: {$left}";
                            })
                            ->color(fn (Get $get, ?EggDistribution $record) => self::total($get('items')) > EggDistribution::available($record) ? 'danger' : null)
                            ->weight('bold'),
                    ]),
            ]);
    }

    /** Repeater state for an equal split of the given number of eggs, skipping zero shares. */
    private static function splitItems(int $eggs): array
    {
        return collect(EggDistribution::equalSplit($eggs))
            ->filter()
            ->mapWithKeys(fn (int $quantity, int $userId) => [(string) Str::uuid() => ['user_id' => $userId, 'quantity' => $quantity]])
            ->all();
    }

    private static function total(?array $items): int
    {
        return (int) collect($items ?? [])->sum(fn ($item) => (int) ($item['quantity'] ?? 0));
    }
}
