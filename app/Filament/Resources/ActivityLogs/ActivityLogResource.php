<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/** Read-only, admin-only view of who changed what (spatie/laravel-activitylog). */
class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    protected static ?string $navigationLabel = 'Activity log';

    protected static ?string $modelLabel = 'activity';

    protected static ?string $pluralModelLabel = 'activity log';

    protected static ?int $navigationSort = 20;

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['causer', 'subject']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('created_at')->label('When')->dateTime('D, j M Y H:i:s'),
            TextEntry::make('causer.name')->label('Who')->placeholder('System'),
            TextEntry::make('description')->label('What')->formatStateUsing(fn (Activity $record) => self::what($record)),
            TextEntry::make('changes')
                ->label('Changes')
                ->state(fn (Activity $record) => self::changes($record))
                ->listWithLineBreaks()
                ->placeholder('—')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M H:i'),
                TextColumn::make('causer.name')->label('Who')->placeholder('System'),
                TextColumn::make('what')
                    ->label('What')
                    ->state(fn (Activity $record) => self::what($record))
                    ->wrap()
                    ->description(fn (Activity $record) => self::changes($record)[0] ?? null),
            ])
            ->filters([
                SelectFilter::make('subject_type')
                    ->label('Record type')
                    ->options(fn () => Activity::query()->whereNotNull('subject_type')->distinct()->pluck('subject_type')
                        ->mapWithKeys(fn (string $type) => [$type => class_basename($type)])),
                SelectFilter::make('causer_id')->label('Who')->options(fn () => User::orderBy('name')->pluck('name', 'id')),
                SelectFilter::make('event')->options(['created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted']),
            ])
            ->recordActions([ViewAction::make()]);
    }

    /** For example "Updated Shift #12". */
    public static function what(Activity $record): string
    {
        $type = $record->subject_type ? class_basename($record->subject_type) : 'Record';

        return ucfirst((string) ($record->event ?? $record->description))." {$type} #{$record->subject_id}";
    }

    /** @return array<int, string> one line per changed field, such as "eggs_collected: 5 → 8" */
    public static function changes(Activity $record): array
    {
        $new = $record->properties['attributes'] ?? [];
        $old = $record->properties['old'] ?? [];

        return collect($new)
            ->map(fn ($value, string $key) => array_key_exists($key, $old)
                ? "{$key}: ".self::show($old[$key]).' → '.self::show($value)
                : "{$key}: ".self::show($value))
            ->values()
            ->all();
    }

    private static function show(mixed $value): string
    {
        return is_array($value) ? json_encode($value) : (string) ($value ?? '—');
    }

    public static function getPages(): array
    {
        return ['index' => ListActivityLogs::route('/')];
    }
}
