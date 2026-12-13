<?php

/*
 * F&B module API routes (ADR-0001): public QR ordering. Included from routes/tenant/api.php.
 */

use App\Domain\Fnb\Http\Controllers\QrOrderController;
use Illuminate\Support\Facades\Route;

// Public QR ordering endpoints: no user login (the QR uuid identifies the table), but the tenant
// must have the F&B QR capability (ADR-0003). Without it they answer 404.
Route::middleware('capability:fnb.qr_order.checkout')->group(function () {
    Route::get('/qr/{qr_uuid}', [QrOrderController::class, 'open'])->name('api.qr.open');
    Route::post('/qr/{session}/checkout', [QrOrderController::class, 'checkout'])->name('api.qr.checkout');
});
