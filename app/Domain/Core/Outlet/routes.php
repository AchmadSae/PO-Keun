<?php

use App\Domain\Core\Outlet\Http\Controllers\OutletController;
use Illuminate\Support\Facades\Route;

// Loaded inside the dashboard group (routes/tenant/web.php).

// Every signed-in user may switch between the outlets they can access.
Route::post('outlets/switch', [OutletController::class, 'switch'])->name('outlets.switch');

Route::middleware('capability:core.outlet.manage')->group(function () {
    Route::resource('outlets', OutletController::class)
        ->except('show')
        ->middlewareFor('index', 'permission:outlets-access')
        ->middlewareFor(['create', 'store'], 'permission:outlets-create')
        ->middlewareFor(['edit', 'update'], 'permission:outlets-update')
        ->middlewareFor('destroy', 'permission:outlets-delete');
});
