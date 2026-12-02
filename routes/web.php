<?php

use App\Http\Controllers\CalendarController;
use App\Http\Controllers\QrCodeController;
use App\Http\Controllers\UserGuideController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

// Opened by scanning the QR code at the coop: login page, or the dashboard when signed in.
Route::redirect('/kandang', '/admin');

Route::prefix('qr')->group(function () {
    Route::get('/poster', [QrCodeController::class, 'poster'])->name('qr.poster');
    Route::get('/download', [QrCodeController::class, 'download'])->name('qr.download');
});

// The member's own shifts of a month as a calendar file; a guest is sent to the login page first.
Route::get('/calendar/{month}', [CalendarController::class, 'month'])->middleware('auth')->name('calendar.month');

// Member user guide (Bahasa Indonesia), public. Rendered from docs/user-guide-member.md.
Route::get('/panduan', [UserGuideController::class, 'show'])->name('guide');
Route::get('/panduan/gambar/{file}', [UserGuideController::class, 'image'])->name('guide.image');
