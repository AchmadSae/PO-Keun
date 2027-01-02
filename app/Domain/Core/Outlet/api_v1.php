<?php

/*
 * Outlet module routes of /api/v1 (ADR-0008). Included from routes/tenant/api_v1.php inside the
 * signed-in group. Every signed-in user may switch between the outlets they can access.
 */

use App\Domain\Core\Outlet\Http\Controllers\Api\V1\OutletController;
use App\Domain\Core\Outlet\Http\Controllers\Api\V1\OutletSwitchController;
use Illuminate\Support\Facades\Route;

Route::post('outlets/switch', OutletSwitchController::class)->name('outlets.switch');

Route::middleware('capability:core.outlet.manage')->group(function () {
    Route::get('outlets/options', [OutletController::class, 'options'])->middleware('permission:outlets-create|outlets-update')->name('outlets.options');
    Route::apiResource('outlets', OutletController::class)
        ->middlewareFor(['index', 'show'], 'permission:outlets-access')
        ->middlewareFor('store', 'permission:outlets-create')
        ->middlewareFor('update', 'permission:outlets-update')
        ->middlewareFor('destroy', 'permission:outlets-delete');
});
