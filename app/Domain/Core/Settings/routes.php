<?php

/*
 * Core module routes (ADR-0001). Included from routes/tenant/web.php inside the
 * dashboard group, so every route keeps auth, verified, password.changed and its permission middleware.
 * Route names and URIs are a contract with the React pages (Ziggy) and must not change.
 */

use App\Domain\Core\Settings\Http\Controllers\SettingController;
use Illuminate\Support\Facades\Route;

// store profile, loyalty and sales target (P6-09: admin only, not the cashier's dashboard-access)
Route::get('/settings/target', [SettingController::class, 'target'])->middleware('permission:settings-access')->name('settings.target');
Route::post('/settings/target', [SettingController::class, 'updateTarget'])->middleware('permission:settings-update')->name('settings.target.update');
Route::get('/settings/store', [SettingController::class, 'storeProfile'])->middleware('permission:settings-access')->name('settings.store');
Route::post('/settings/store', [SettingController::class, 'updateStoreProfile'])->middleware('permission:settings-update')->name('settings.store.update');
Route::get('/settings/loyalty', [SettingController::class, 'loyalty'])->middleware('permission:settings-access')->name('settings.loyalty');
Route::post('/settings/loyalty', [SettingController::class, 'updateLoyalty'])->middleware('permission:settings-update')->name('settings.loyalty.update');
