<?php

namespace App\Filament\Pages;

use App\Services\Changelog;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use UnitEnum;

/** The app updates, newest first, for the admins. Opening the page marks them as read. */
class WhatsNew extends Page
{
    protected string $view = 'filament.pages.whats-new';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    protected static ?string $navigationLabel = "What's new";

    protected static ?string $title = "What's new";

    protected static ?int $navigationSort = 40;

    /** What the admin had read before opening the page, so the new entries can still be marked "New". */
    public ?Carbon $readUntil = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function mount(): void
    {
        $user = auth()->user();
        $this->readUntil = $user->changelog_seen_until;
        $user->markUpdatesRead();
    }

    protected function getViewData(): array
    {
        return ['entries' => Changelog::entries()];
    }

    public function isNew(array $entry): bool
    {
        return $this->readUntil === null || $entry['at']->gt($this->readUntil);
    }
}
