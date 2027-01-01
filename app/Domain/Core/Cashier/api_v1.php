<?php

/*
 * Cashier module routes of /api/v1 (ADR-0008). Included from routes/tenant/api_v1.php inside the
 * signed-in group with capability core.pos.checkout.
 */

use App\Domain\Core\Cashier\Http\Controllers\Api\V1\CashierShiftController;
use Illuminate\Support\Facades\Route;

Route::prefix('cashier-shifts')->name('cashier-shifts.')->group(function () {
    Route::get('/', [CashierShiftController::class, 'index'])->middleware('permission:cashier-shifts-access')->name('index');
    Route::post('/', [CashierShiftController::class, 'store'])->middleware('permission:cashier-shifts-open')->name('store');
    Route::get('{cashierShift}', [CashierShiftController::class, 'show'])->middleware('permission:cashier-shifts-access')->name('show');
    Route::post('{cashierShift}/close', [CashierShiftController::class, 'close'])->middleware('permission:cashier-shifts-close')->name('close');
});
