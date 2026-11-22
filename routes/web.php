<?php

use App\Http\Controllers\QrCodeController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Opened by scanning the QR code at the coop: login page, or the dashboard when signed in.
Route::redirect('/kandang', '/admin');

Route::prefix('qr')->group(function () {
    Route::get('/poster', [QrCodeController::class, 'poster'])->name('qr.poster');
    Route::get('/download', [QrCodeController::class, 'download'])->name('qr.download');
});
