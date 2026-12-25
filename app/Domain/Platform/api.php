<?php

/*
 * Platform webhooks (ADR-0001), bound to the central domains by bootstrap/app.php with the `api` group
 * (no session, no CSRF). They never resolve a tenant: invoices belong to the platform, not to a merchant.
 * Kept outside /api/ because that prefix is the tenant API described by docs/api/openapi.json.
 */

use App\Domain\Platform\Http\Controllers\BillingWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('billing/webhooks')->name('platform.billing.webhooks.')->group(function () {
    Route::post('/midtrans', [BillingWebhookController::class, 'midtrans'])->name('midtrans');
    Route::post('/xendit', [BillingWebhookController::class, 'xendit'])->name('xendit');
});
