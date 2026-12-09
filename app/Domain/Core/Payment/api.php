<?php

/*
 * Payment module API routes (ADR-0001). Included from routes/tenant/api.php inside the tenant
 * "api" group, so the tenant is resolved from the host. Webhooks are per tenant:
 * https://<slug>.<domain>/api/webhooks/... so the merchant's own PaymentSetting is used (ADR-0002, TEN-004).
 */

use App\Domain\Core\Payment\Http\Controllers\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

// Payment gateway webhooks (no auth required)
Route::prefix('webhooks')->group(function () {
    Route::post('/midtrans', [PaymentWebhookController::class, 'midtrans'])->name('webhooks.midtrans');
    Route::post('/xendit', [PaymentWebhookController::class, 'xendit'])->name('webhooks.xendit');
});
