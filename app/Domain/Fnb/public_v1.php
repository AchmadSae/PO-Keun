<?php

/*
 * Public F&B routes of /api/v1/public (ADR-0008, P7-06.8): no login, like app/Domain/Fnb/api.php,
 * which keeps running until the new frontend is in use. The outlet is the one of the token
 * (ADR-0004); without the capability they answer 404. The GET sets the XSRF cookie checkout needs.
 */

use App\Domain\Fnb\Http\Controllers\Api\V1\PublicController;
use App\Domain\Fnb\Http\Middleware\ResolveTableOutlet;
use Illuminate\Support\Facades\Route;

Route::middleware([ResolveTableOutlet::class, 'capability:fnb.qr_order.checkout', 'throttle:qr-order'])->group(function () {
    Route::get('qr/{qr_uuid}', [PublicController::class, 'open'])->name('qr.open');
    Route::get('table-sessions/{session}/menu', [PublicController::class, 'menu'])->name('table-sessions.menu');
    Route::post('table-sessions/{session}/checkout', [PublicController::class, 'checkout'])->name('table-sessions.checkout');
    Route::get('orders/{token}', [PublicController::class, 'order'])->name('orders.show');
});

Route::get('queue-display/{display_token}', [PublicController::class, 'queueDisplay'])
    ->middleware([ResolveTableOutlet::class, 'capability:fnb.queue.manage', 'throttle:queue-display'])->name('queue-display');
