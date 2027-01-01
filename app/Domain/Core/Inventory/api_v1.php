<?php

/*
 * Inventory routes of /api/v1 (ADR-0008, P7-06.5). Included from routes/tenant/api_v1.php behind
 * capability:core.inventory.manage, with the permissions of the dashboard.
 */

use App\Domain\Core\Inventory\Http\Controllers\Api\V1\GoodsReceivingController;
use App\Domain\Core\Inventory\Http\Controllers\Api\V1\InventoryProductController;
use App\Domain\Core\Inventory\Http\Controllers\Api\V1\ProductBatchController;
use App\Domain\Core\Inventory\Http\Controllers\Api\V1\StockMutationController;
use App\Domain\Core\Inventory\Http\Controllers\Api\V1\StockOpnameController;
use App\Domain\Core\Inventory\Http\Controllers\Api\V1\StockTransferController;
use Illuminate\Support\Facades\Route;

// The forms and filters of these documents search products, also for a user who cannot manage them.
Route::get('inventory/products', [InventoryProductController::class, 'index'])
    ->middleware('permission:stock-opnames-create|stock-transfers-create|stock-mutations-access|product-batches-access')->name('inventory.products');
Route::get('stock-mutations', [StockMutationController::class, 'index'])->middleware('permission:stock-mutations-access')->name('stock-mutations.index');
Route::get('product-batches', [ProductBatchController::class, 'index'])->middleware('permission:product-batches-access')->name('product-batches.index');

Route::prefix('stock-opnames')->name('stock-opnames.')->group(function () {
    Route::get('/', [StockOpnameController::class, 'index'])->middleware('permission:stock-opnames-access')->name('index');
    Route::post('/', [StockOpnameController::class, 'store'])->middleware('permission:stock-opnames-create')->name('store');
    Route::get('{stockOpname}', [StockOpnameController::class, 'show'])->middleware('permission:stock-opnames-access')->name('show');
    Route::patch('{stockOpname}', [StockOpnameController::class, 'update'])->middleware('permission:stock-opnames-create')->name('update');
    Route::post('{stockOpname}/items', [StockOpnameController::class, 'storeItem'])->middleware('permission:stock-opnames-create')->name('items.store');
    Route::patch('{stockOpname}/items/{item}', [StockOpnameController::class, 'updateItem'])->middleware('permission:stock-opnames-create')->name('items.update');
    Route::post('{stockOpname}/finalize', [StockOpnameController::class, 'finalize'])->middleware('permission:stock-opnames-finalize')->name('finalize');
});

Route::prefix('goods-receivings')->name('goods-receivings.')->group(function () {
    // A supplier return is made from a receiving.
    Route::middleware('permission:goods-receivings-access|supplier-returns-create')->group(function () {
        Route::get('/', [GoodsReceivingController::class, 'index'])->name('index');
        Route::get('{goodsReceiving}', [GoodsReceivingController::class, 'show'])->name('show');
    });
    Route::post('/', [GoodsReceivingController::class, 'store'])->middleware('permission:goods-receivings-create')->name('store');
});

Route::prefix('stock-transfers')->name('stock-transfers.')->group(function () {
    Route::get('/', [StockTransferController::class, 'index'])->middleware('permission:stock-transfers-access')->name('index');
    Route::get('outlets', [StockTransferController::class, 'outlets'])->middleware('permission:stock-transfers-create')->name('outlets');
    Route::post('/', [StockTransferController::class, 'store'])->middleware('permission:stock-transfers-create')->name('store');
    Route::get('{stockTransfer}', [StockTransferController::class, 'show'])->middleware('permission:stock-transfers-access')->name('show');
    Route::post('{stockTransfer}/send', [StockTransferController::class, 'send'])->middleware('permission:stock-transfers-send')->name('send');
    Route::post('{stockTransfer}/receive', [StockTransferController::class, 'receive'])->middleware('permission:stock-transfers-receive')->name('receive');
    Route::post('{stockTransfer}/cancel', [StockTransferController::class, 'cancel'])->middleware('permission:stock-transfers-cancel')->name('cancel');
});
