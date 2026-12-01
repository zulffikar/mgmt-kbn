<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\WhatsNew;
use Filament\Widgets\Widget;

/**
 * Tells the admins that the app was updated, until they have opened the list. A banner and not a
 * pop-up: a remembered login can last for days, and the pop-ups already in use would pile up.
 */
class WhatsNewBanner extends Widget
{
    protected static ?int $sort = -8;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.whats-new-banner';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isAdmin() && $user->unreadUpdates()->isNotEmpty();
    }

    protected function getViewData(): array
    {
        return ['updates' => auth()->user()->unreadUpdates(), 'url' => WhatsNew::getUrl()];
    }
}
