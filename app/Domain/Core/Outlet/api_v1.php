<?php

/*
 * Outlet module routes of /api/v1 (ADR-0008). Included from routes/tenant/api_v1.php inside the
 * signed-in group. Every signed-in user may switch between the outlets they can access.
 */

use App\Domain\Core\Outlet\Http\Controllers\Api\V1\OutletSwitchController;
use Illuminate\Support\Facades\Route;

Route::post('outlets/switch', OutletSwitchController::class)->name('outlets.switch');
