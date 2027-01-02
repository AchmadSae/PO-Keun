<?php

/*
 * Settings routes of /api/v1 (ADR-0008, P7-06.7). Included from routes/tenant/api_v1.php inside the
 * signed-in group, with the permissions of the dashboard.
 */

use App\Domain\Core\Settings\Http\Controllers\Api\V1\SettingController;
use Illuminate\Support\Facades\Route;

Route::prefix('settings')->name('settings.')->group(function () {
    Route::middleware('permission:settings-access')->group(function () {
        Route::get('store', [SettingController::class, 'storeProfile'])->name('store');
        Route::get('target', [SettingController::class, 'target'])->name('target');
        Route::get('loyalty', [SettingController::class, 'loyalty'])->name('loyalty');
    });
    Route::middleware('permission:settings-update')->group(function () {
        Route::put('store', [SettingController::class, 'updateStoreProfile'])->name('store.update');
        Route::put('target', [SettingController::class, 'updateTarget'])->name('target.update');
        Route::put('loyalty', [SettingController::class, 'updateLoyalty'])->name('loyalty.update');
    });
});
