<?php

namespace App\Filament\Pages;

use App\Http\Controllers\QrCodeController;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Shows the QR code to print and put up at the coop (admin only). */
class QrCode extends Page
{
    protected string $view = 'filament.pages.qr-code';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    protected static ?string $navigationLabel = 'QR code';

    protected static ?string $title = 'QR code for the coop';

    protected static ?int $navigationSort = 35;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function getTarget(): string
    {
        return QrCodeController::target();
    }

    public function getSvg(): HtmlString
    {
        return new HtmlString(QrCodeController::svg());
    }

    /** A phone cannot open localhost, so a code made from that address would be useless. */
    public function isLocalAddress(): bool
    {
        return in_array(parse_url($this->getTarget(), PHP_URL_HOST), ['localhost', '127.0.0.1', '::1'], true);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print poster')
                ->icon(Heroicon::OutlinedPrinter)
                ->url(route('qr.poster'), shouldOpenInNewTab: true),
            Action::make('download')
                ->label('Download SVG')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(route('qr.download')),
        ];
    }
}
