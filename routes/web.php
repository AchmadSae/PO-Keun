<?php

use App\Domain\Platform\Http\Controllers\PlatformAuditController;
use App\Domain\Platform\Http\Controllers\PlatformAuthController;
use App\Domain\Platform\Http\Controllers\TenantController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Central Routes (platform domains only)
|--------------------------------------------------------------------------
|
| Registered once per domain in config('tenancy.central_domains') from
| bootstrap/app.php. Merchant routes live in routes/tenant.php.
|
*/

Route::get('/', function () {
    return Inertia::render('Platform/Landing');
})->name('central.home');

Route::prefix('platform')->name('platform.')->group(function () {
    Route::middleware('guest:platform')->group(function () {
        Route::get('/login', [PlatformAuthController::class, 'create'])->name('login');
        Route::post('/login', [PlatformAuthController::class, 'store'])
            ->middleware('throttle:5,1')
            ->name('login.store');
    });

    Route::middleware('auth:platform')->group(function () {
        Route::post('/logout', [PlatformAuthController::class, 'destroy'])->name('logout');
        Route::get('/', [TenantController::class, 'index'])->name('tenants.index');
        Route::get('/audit', [PlatformAuditController::class, 'index'])->name('audit.index');
    });
});
