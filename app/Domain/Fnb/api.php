<?php

/*
 * F&B module API routes (ADR-0001): public QR ordering. Included from routes/tenant/api.php.
 */

use App\Domain\Fnb\Http\Controllers\QrOrderController;
use Illuminate\Support\Facades\Route;

// Public QR ordering endpoints (no auth; the QR uuid is the capability)
Route::get('/qr/{qr_uuid}', [QrOrderController::class, 'open'])->name('api.qr.open');
Route::post('/qr/{session}/checkout', [QrOrderController::class, 'checkout'])->name('api.qr.checkout');
