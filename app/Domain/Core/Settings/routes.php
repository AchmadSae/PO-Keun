<?php

/*
 * Core module routes (ADR-0001). Included from routes/tenant/web.php inside the
 * dashboard group, so every route keeps auth, verified, password.changed and its permission middleware.
 * Route names and URIs are a contract with the React pages (Ziggy) and must not change.
 */

use Illuminate\Support\Facades\Route;

// settings target penjualan
Route::get('/settings/target', [\App\Domain\Core\Settings\Http\Controllers\SettingController::class, 'target'])->middleware('permission:dashboard-access')->name('settings.target');
Route::post('/settings/target', [\App\Domain\Core\Settings\Http\Controllers\SettingController::class, 'updateTarget'])->middleware('permission:dashboard-access')->name('settings.target.update');
Route::get('/settings/store', [\App\Domain\Core\Settings\Http\Controllers\SettingController::class, 'storeProfile'])->middleware('permission:dashboard-access')->name('settings.store');
Route::post('/settings/store', [\App\Domain\Core\Settings\Http\Controllers\SettingController::class, 'updateStoreProfile'])->middleware('permission:dashboard-access')->name('settings.store.update');
Route::get('/settings/loyalty', [\App\Domain\Core\Settings\Http\Controllers\SettingController::class, 'loyalty'])->middleware('permission:dashboard-access')->name('settings.loyalty');
Route::post('/settings/loyalty', [\App\Domain\Core\Settings\Http\Controllers\SettingController::class, 'updateLoyalty'])->middleware('permission:dashboard-access')->name('settings.loyalty.update');
