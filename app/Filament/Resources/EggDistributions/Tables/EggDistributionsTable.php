<?php

namespace App\Filament\Resources\EggDistributions\Tables;

use App\Filament\Exports\EggDistributionExporter;
use App\Models\EggBatch;
use App\Models\EggDistribution;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EggDistributionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'batch']))
            ->defaultSort('distributed_on', 'desc')
            ->paginationPageOptions([25])
            ->hiddenFilterIndicators()
            ->columns([
                Split::make([
                    Stack::make([
                        TextColumn::make('distributed_on')->date('j')->size(TextSize::Large)->weight(FontWeight::Medium)->alignCenter(),
                        TextColumn::make('month')
                            ->state(fn (EggDistribution $record) => $record->distributed_on->format('M'))
                            ->size(TextSize::ExtraSmall)
                            ->color('gray')
                            ->alignCenter(),
                    ])->grow(false)->extraAttributes(['style' => 'width: 2.5rem; flex: none;']),
                    Stack::make([
                        TextColumn::make('user.display_name')->weight(FontWeight::Medium)
                            ->description(fn (EggDistribution $record) => collect([$record->batch?->label(), $record->notes])->filter()->join(' · ') ?: null),
                    ]),
                    TextColumn::make('quantity')
                        ->formatStateUsing(fn (int $state) => $state === 0 ? 'Skipped' : $state.' '.($state === 1 ? 'egg' : 'eggs'))
                        ->color(fn (int $state) => $state === 0 ? 'gray' : null)
                        ->weight(FontWeight::Medium)
                        ->grow(false),
                ]),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(EggDistributionExporter::class)
                    ->formats([ExportFormat::Xlsx])
                    ->columnMapping(false)
                    ->label('Export to Excel')
                    ->visible(fn () => auth()->user()?->isAdmin()),
            ])
            ->filters([
                SelectFilter::make('egg_batch_id')->label('Batch')->options(fn () => EggBatch::orderByDesc('number')->get()->mapWithKeys(fn (EggBatch $b) => [$b->id => $b->label()])),
                SelectFilter::make('user_id')->label('Family')->options(fn () => User::options()),
                Filter::make('mine')
                    ->label('My family only')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->where('user_id', auth()->id())),
                Filter::make('date')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'], fn (Builder $q, $date) => $q->whereDate('distributed_on', '>=', $date))
                        ->when($data['until'], fn (Builder $q, $date) => $q->whereDate('distributed_on', '<=', $date))),
            ])
            ->recordActionsPosition(RecordActionsPosition::AfterColumns)
            ->recordActions([
                ViewAction::make()->iconButton(),
                EditAction::make()->iconButton(),
            ]);
    }
}
