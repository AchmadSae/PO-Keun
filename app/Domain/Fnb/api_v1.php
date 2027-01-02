<?php

/*
 * F&B dashboard routes of /api/v1 (ADR-0008, P7-06.8). Included from routes/tenant/api_v1.php,
 * with the capabilities and permissions of the dashboard. Records are of the current outlet.
 */

use App\Domain\Fnb\Http\Controllers\Api\V1\KitchenController;
use App\Domain\Fnb\Http\Controllers\Api\V1\ModifierGroupController;
use App\Domain\Fnb\Http\Controllers\Api\V1\QueueDisplayController;
use App\Domain\Fnb\Http\Controllers\Api\V1\ReservationController;
use App\Domain\Fnb\Http\Controllers\Api\V1\TableController;
use App\Domain\Fnb\Http\Controllers\TableController as TableQrController;
use Illuminate\Support\Facades\Route;

Route::prefix('tables')->name('tables.')->middleware('capability:fnb.table.manage')->group(function () {
    Route::get('/', [TableController::class, 'index'])->middleware('permission:tables-access')->name('index');
    Route::post('/', [TableController::class, 'store'])->middleware('permission:tables-create')->name('store');
    Route::put('{table}', [TableController::class, 'update'])->middleware('permission:tables-update')->name('update');
    Route::post('{table}/deactivate', [TableController::class, 'deactivate'])->middleware('permission:tables-update')->name('deactivate');
    Route::post('{table}/activate', [TableController::class, 'activate'])->middleware('permission:tables-update')->name('activate');
    Route::post('{table}/regenerate-qr', [TableController::class, 'regenerateQr'])->middleware('permission:tables-update')->name('regenerate-qr');
    Route::get('{table}/qr', [TableQrController::class, 'qr'])->middleware('permission:tables-access')->name('qr');
});

Route::prefix('reservations')->name('reservations.')->middleware(['capability:fnb.reservation.manage', 'permission:reservations-access'])->group(function () {
    Route::get('/', [ReservationController::class, 'index'])->name('index');
    Route::get('tables', [ReservationController::class, 'tables'])->name('tables');
    Route::post('/', [ReservationController::class, 'store'])->middleware('permission:reservations-create')->name('store');
    Route::patch('{fnbReservation}/status', [ReservationController::class, 'updateStatus'])->middleware('permission:reservations-update')->name('status.update');
});

Route::prefix('modifier-groups')->name('modifier-groups.')->middleware('capability:fnb.modifier.manage')->group(function () {
    Route::get('/', [ModifierGroupController::class, 'index'])->middleware('permission:modifiers-access')->name('index');
    Route::get('products', [ModifierGroupController::class, 'products'])->middleware('permission:modifiers-create|modifiers-update')->name('products');
    Route::get('{modifierGroup}', [ModifierGroupController::class, 'show'])->middleware('permission:modifiers-access|modifiers-update')->name('show');
    Route::post('/', [ModifierGroupController::class, 'store'])->middleware('permission:modifiers-create')->name('store');
    Route::put('{modifierGroup}', [ModifierGroupController::class, 'update'])->middleware('permission:modifiers-update')->name('update');
    Route::delete('{modifierGroup}', [ModifierGroupController::class, 'destroy'])->middleware('permission:modifiers-delete')->name('destroy');
});

Route::prefix('kitchen/orders')->name('kitchen.orders.')->middleware(['capability:fnb.kitchen.manage', 'permission:kitchen-access'])->group(function () {
    Route::get('/', [KitchenController::class, 'index'])->name('index');
    Route::patch('{fnbOrderQueue}/status', [KitchenController::class, 'updateStatus'])->name('status.update');
});

// The screen shows the kitchen's queue; replacing its link is like replacing a table's QR code.
Route::prefix('queue-display')->name('queue-display.')->middleware('capability:fnb.queue.manage')->group(function () {
    Route::get('/', [QueueDisplayController::class, 'show'])->middleware('permission:kitchen-access|tables-update')->name('show');
    Route::post('token', [QueueDisplayController::class, 'issue'])->middleware('permission:tables-update')->name('token');
});
