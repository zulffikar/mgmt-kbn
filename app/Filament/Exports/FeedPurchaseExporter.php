<?php

namespace App\Filament\Exports;

use App\Models\FeedPurchase;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** One row per feed purchase, with how long it lasted and what it cost. Admins only. */
class FeedPurchaseExporter extends Exporter
{
    protected static ?string $model = FeedPurchase::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->reorder('purchased_on')->orderBy('id');
    }

    public static function getColumns(): array
    {
        $date = fn (?Carbon $d) => $d?->toDateString();

        return [
            ExportColumn::make('bought')->state(fn (FeedPurchase $r) => $date($r->purchased_on)),
            ExportColumn::make('kg')->state(fn (FeedPurchase $r) => $r->quantity_kg),
            ExportColumn::make('price')->state(fn (FeedPurchase $r) => $r->price),
            ExportColumn::make('first_used')->state(fn (FeedPurchase $r) => $date($r->started_on)),
            ExportColumn::make('finished')->state(fn (FeedPurchase $r) => $date($r->finished_on)),
            ExportColumn::make('days')->state(fn (FeedPurchase $r) => $r->daysUsed()),
            ExportColumn::make('eggs_collected')->state(fn (FeedPurchase $r) => $r->started_on ? $r->eggsCollected() : null),
            ExportColumn::make('cost_per_egg')->state(function (FeedPurchase $r) {
                $eggs = $r->started_on ? $r->eggsCollected() : 0;

                return $r->price !== null && $eggs > 0 ? round($r->price / $eggs) : null;
            }),
            ExportColumn::make('notes'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your feed export has completed and '.Str::of('row')->counted($export->successful_rows).' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' '.Str::of('row')->counted($failedRowsCount).' failed to export.';
        }

        return $body;
    }
}
