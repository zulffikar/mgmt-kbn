<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\FeedPurchases\FeedPurchaseResource;
use App\Models\FeedPurchase;
use Filament\Widgets\Widget;

/** A reminder on the admin's dashboard when the feed in use is expected to run out soon. */
class FeedLowBanner extends Widget
{
    protected static ?int $sort = -9;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.feed-low-banner';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $forecast = FeedPurchase::forecast();

        return auth()->user()?->isAdmin() && $forecast !== null && $forecast['daysLeft'] <= FeedPurchase::warnDays();
    }

    protected function getViewData(): array
    {
        return ['forecast' => FeedPurchase::forecast(), 'url' => FeedPurchaseResource::getUrl('index')];
    }
}
