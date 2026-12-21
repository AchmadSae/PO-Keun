<?php

/*
 * Kitchen dashboard routes (ADR-0001, P4-05). Included from routes/tenant/web.php inside the
 * dashboard group, behind capability:fnb.kitchen.manage, so every route also keeps auth,
 * verified, password.changed and outlet. Route names and URIs are a contract with the
 * React page (Ziggy) and must not change.
 */

use App\Domain\Fnb\Http\Controllers\KitchenController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:kitchen-access')->group(function () {
    Route::get('kitchen', [KitchenController::class, 'index'])->name('kitchen.index');
    Route::get('kitchen/data', [KitchenController::class, 'data'])->name('kitchen.data');
    Route::patch('kitchen/{fnbOrderQueue}/status', [KitchenController::class, 'updateStatus'])->name('kitchen.status.update');
});
