<?php

namespace App\Http\Controllers;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Response;

/**
 * The QR code printed for the coop. It only holds the address of the app (never a
 * password or token): scanning opens the login page, or the dashboard when the
 * phone is already signed in (the root address redirects to /admin).
 */
class QrCodeController extends Controller
{
    /** The address in the QR code: the app's real domain (QR_URL), so the printed code never has to change. */
    public static function target(): string
    {
        return config('kebun.qr_url');
    }

    public static function svg(?string $target = null): string
    {
        $renderer = new ImageRenderer(new RendererStyle(400, 2), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($target ?? self::target(), 'UTF-8', ErrorCorrectionLevel::M());
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    public function download(): Response
    {
        $this->authorizeAdmin();

        return response(self::svg(), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="kebun-komunal-qr.svg"',
        ]);
    }

    public function poster()
    {
        $this->authorizeAdmin();

        return view('qr.poster', ['svg' => self::svg(), 'target' => self::target()]);
    }
}
