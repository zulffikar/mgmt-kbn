<?php

namespace App\Filament\Resources\EggDistributions\Tables;

use App\Filament\Exports\EggDistributionExporter;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EggDistributionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('distributed_on', 'desc')
            ->columns([
                TextColumn::make('distributed_on')
                    ->label('Date')
                    ->date('D, j M Y')
                    ->weight('bold'),
                TextColumn::make('user.display_name')
                    ->label('Family'),
                TextColumn::make('quantity')
                    ->label('Total eggs')
                    ->suffix(' eggs'),
                TextColumn::make('notes')
                    ->limit(40)
                    ->placeholder('—'),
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
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
