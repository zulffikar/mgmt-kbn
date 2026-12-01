<?php

namespace App\Filament\Resources\FeedPurchases\Tables;

use App\Filament\Actions\FinishFeedAction;
use App\Filament\Actions\StartFeedAction;
use App\Filament\Exports\FeedPurchaseExporter;
use App\Models\FeedPurchase;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * One line per purchase. Members see how long each lot lasted; amounts, prices, and notes are
 * only ever put into the page for admins (they are not hidden with CSS, they are not rendered).
 */
class FeedPurchasesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('purchased_on', 'desc')
            ->paginationPageOptions([25])
            ->emptyStateHeading('No feed purchases yet')
            ->columns([
                Split::make([
                    Stack::make([
                        TextColumn::make('purchased_on')->date('j')->size(TextSize::Large)->weight(FontWeight::Medium)->alignCenter(),
                        TextColumn::make('month')
                            ->state(fn (FeedPurchase $record) => $record->purchased_on->format('M'))
                            ->size(TextSize::ExtraSmall)
                            ->color('gray')
                            ->alignCenter(),
                    ])->grow(false)->extraAttributes(['style' => 'width: 2.5rem; flex: none;']),
                    Stack::make([
                        TextColumn::make('headline')
                            ->state(fn (FeedPurchase $record) => self::headline($record))
                            ->weight(FontWeight::Medium)
                            ->color(fn (FeedPurchase $record) => $record->status() === FeedPurchase::IN_USE ? 'info' : null)
                            ->description(fn (FeedPurchase $record) => self::detail($record)),
                    ]),
                ]),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(FeedPurchaseExporter::class)
                    ->formats([ExportFormat::Xlsx])
                    ->columnMapping(false)
                    ->label('Export to Excel')
                    ->visible(fn () => auth()->user()?->isAdmin()),
            ])
            ->recordActionsPosition(RecordActionsPosition::AfterColumns)
            ->recordActions([
                StartFeedAction::make(),
                FinishFeedAction::make(),
                EditAction::make()->iconButton(),
            ]);
    }

    private static function headline(FeedPurchase $record): string
    {
        $days = $record->daysUsed();

        return match ($record->status()) {
            FeedPurchase::FINISHED => 'Lasted '.$days.' '.Str::plural('day', $days),
            FeedPurchase::IN_USE => 'In use · day '.$days,
            default => 'Not opened yet',
        };
    }

    private static function detail(FeedPurchase $record): ?string
    {
        $parts = [];

        if ($record->started_on) {
            $parts[] = 'Opened '.$record->started_on->format('j M');
        }
        if ($record->finished_on) {
            $parts[] = 'finished '.$record->finished_on->format('j M');
        }

        if (auth()->user()?->isAdmin()) {
            $parts[] = rtrim(rtrim(number_format($record->quantity_kg, 2, '.', ''), '0'), '.').' kg';
            if ($record->price !== null) {
                $parts[] = FeedPurchase::rupiah($record->price);
            }
            if ($record->notes) {
                $parts[] = $record->notes;
            }
        }

        return $parts ? implode(' · ', $parts) : null;
    }
}
