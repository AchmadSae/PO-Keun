<?php

/*
 * Platform pages shown to tenant users (ADR-0001). Required from routes/tenant/web.php inside the
 * dashboard group (auth, verified, password.changed, outlet), before the subscription gate so the
 * page stays reachable while the subscription grants nothing.
 */

use App\Domain\Platform\Http\Controllers\TenantSubscriptionController;
use Illuminate\Support\Facades\Route;

Route::get('/subscription', [TenantSubscriptionController::class, 'show'])->name('subscription.show');
