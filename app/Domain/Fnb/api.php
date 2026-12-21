<?php

/*
 * F&B module API routes (ADR-0001): public QR ordering. Included from routes/tenant/api.php.
 */

use App\Domain\Fnb\Http\Controllers\PublicOrderController;
use App\Domain\Fnb\Http\Controllers\QrOrderController;
use App\Domain\Fnb\Http\Controllers\QueueDisplayController;
use App\Domain\Fnb\Http\Middleware\ResolveTableOutlet;
use Illuminate\Support\Facades\Route;

// Public QR ordering endpoints: no user login (the QR uuid identifies the table), but the tenant
// must have the F&B QR capability (ADR-0003). Without it they answer 404. The outlet is the
// table's (ADR-0004), resolved first so the capability check uses that outlet's profile.
// Rate limited (P4-01): these are open to anyone who can scan the table's QR code.
Route::middleware([ResolveTableOutlet::class, 'capability:fnb.qr_order.checkout', 'throttle:'.config('security.fnb.qr_rate_limit')])->group(function () {
    Route::get('/qr/{qr_uuid}', [QrOrderController::class, 'open'])->name('api.qr.open');
    Route::get('/qr/{session}/menu', [QrOrderController::class, 'menu'])->name('api.qr.menu');
    Route::post('/qr/{session}/checkout', [QrOrderController::class, 'checkout'])->name('api.qr.checkout');

    // P4-03: public order-status/receipt data, polled by the customer's browser. The token is
    // opaque and random (never the database id or the sequential invoice), so it cannot be guessed.
    Route::get('/order-status/{token}', [PublicOrderController::class, 'status'])->name('api.order.status');
});

// P4-04: the outlet's public queue display screen, no login, gated by its own capability
// (ADR-0003) because a screen is a different thing to turn on than self-order checkout.
Route::middleware([ResolveTableOutlet::class, 'capability:fnb.queue.manage', 'throttle:'.config('security.fnb.qr_rate_limit')])->group(function () {
    Route::get('/queue-display/{display_token}', [QueueDisplayController::class, 'data'])->name('api.queue.display');
});
