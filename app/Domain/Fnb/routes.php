<?php

/*
 * F&B module web routes (ADR-0001): the public QR menu and order-status page shells
 * (P4-01, P4-03). No login — the QR uuid or order token identifies the table/order; the
 * outlet and the `fnb.qr_order.checkout` capability are enforced by the API the page calls
 * (app/Domain/Fnb/api.php), not here. Included directly from routes/tenant/web.php, outside
 * the `dashboard` group.
 */

use App\Domain\Fnb\Http\Controllers\PublicOrderController;
use App\Domain\Fnb\Http\Controllers\QrOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/order/{qr_uuid}', [QrOrderController::class, 'page'])->name('fnb.qr.page');

// P4-03: public order-status/receipt page shell, keyed by the transaction's opaque token.
Route::get('/order-status/{token}', [PublicOrderController::class, 'page'])->name('fnb.order.status');
