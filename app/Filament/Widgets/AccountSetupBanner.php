<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

/**
 * A reminder at the top of the dashboard for members who have not finished the account set-up
 * (real email and own password). The pop-up only shows once per login session, and a remembered
 * login can last for days, so this banner stays until the set-up is done.
 */
class AccountSetupBanner extends Widget
{
    protected static ?int $sort = -10;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.account-setup-banner';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && (! $user->isOnboarded() || $user->hasPlaceholderEmail());
    }

    public function hasPlaceholderEmail(): bool
    {
        return auth()->user()->hasPlaceholderEmail();
    }
}
