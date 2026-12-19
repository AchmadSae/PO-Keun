<?php

/*
 * F&B module web routes (ADR-0001): the public QR menu page shell (P4-01). No login — the
 * QR uuid identifies the table; the outlet and the `fnb.qr_order.checkout` capability are
 * enforced by the API the page calls (app/Domain/Fnb/api.php), not here. Included directly
 * from routes/tenant/web.php, outside the `dashboard` group.
 */

use App\Domain\Fnb\Http\Controllers\QrOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/order/{qr_uuid}', [QrOrderController::class, 'page'])->name('fnb.qr.page');
