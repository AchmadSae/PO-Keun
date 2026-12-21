<?php

/*
 * F&B module web routes (ADR-0001): the public QR menu, order-status and queue-display page
 * shells (P4-01, P4-03, P4-04). No login — the QR uuid/order token/display token identifies
 * the table/order/screen; the outlet and the capability are enforced by the API the page calls
 * (app/Domain/Fnb/api.php), not here. Included directly from routes/tenant/web.php, outside
 * the `dashboard` group.
 */

use App\Domain\Fnb\Http\Controllers\PublicOrderController;
use App\Domain\Fnb\Http\Controllers\QrOrderController;
use App\Domain\Fnb\Http\Controllers\QueueDisplayController;
use Illuminate\Support\Facades\Route;

Route::get('/order/{qr_uuid}', [QrOrderController::class, 'page'])->name('fnb.qr.page');

// P4-03: public order-status/receipt page shell, keyed by the transaction's opaque token.
Route::get('/order-status/{token}', [PublicOrderController::class, 'page'])->name('fnb.order.status');

// P4-04: public queue-display page shell, keyed by the outlet's opaque display token.
Route::get('/queue-display/{display_token}', [QueueDisplayController::class, 'page'])->name('fnb.queue.display');
