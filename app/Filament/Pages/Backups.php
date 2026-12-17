<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Lists the backups made by spatie/laravel-backup, lets admins download them and start a new one. */
class Backups extends Page
{
    protected string $view = 'filament.pages.backups';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    protected static ?string $navigationLabel = 'Backups';

    protected static ?string $title = 'Backups';

    protected static ?int $navigationSort = 40;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    /** Where spatie/laravel-backup stores the zip files (first configured disk). */
    private static function disk(): Filesystem
    {
        return Storage::disk(config('backup.backup.destination.disks')[0]);
    }

    private static function directory(): string
    {
        return config('backup.backup.name');
    }

    /** Why the backup folder could not be read, shown on the page instead of a 500 error. */
    public ?string $error = null;

    /** @return array<int, array{file: string, size: string, made: Carbon}> newest first */
    public function getBackups(): array
    {
        $disk = self::disk();

        try {
            $files = $disk->files(self::directory());
        } catch (FilesystemException $e) {
            report($e);
            $this->error = 'The backup folder cannot be read by the web server. On the server, run: chmod -R g+rwX storage/app/private';

            return [];
        }

        return collect($files)
            ->filter(fn (string $path) => str_ends_with($path, '.zip'))
            ->map(fn (string $path) => [
                'file' => basename($path),
                'size' => Number::fileSize($disk->size($path), 1),
                'made' => Carbon::createFromTimestamp($disk->lastModified($path), config('app.timezone')),
            ])
            ->sortByDesc('made')
            ->values()
            ->all();
    }

    /** Only files listed above can be downloaded, never an arbitrary path. */
    public function download(string $file): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(collect($this->getBackups())->contains('file', $file), 404);

        return self::disk()->download(self::directory().'/'.$file);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backup')
                ->label('Back up now')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->requiresConfirmation()
                ->modalDescription('Saves the database and the app files. It runs in the background and appears in the list below within a minute or so.')
                ->action(function () {
                    Artisan::queue('backup:run');

                    Notification::make()->title('Backup started')->body('It will appear in the list when it finishes.')->success()->send();
                }),
        ];
    }
}
