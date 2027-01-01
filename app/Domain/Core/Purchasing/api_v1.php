<?php

/*
 * Purchasing routes of /api/v1 (ADR-0008, P7-06.5). Included from routes/tenant/api_v1.php behind
 * capability:core.purchasing.manage, with the permissions of the dashboard. Suppliers, purchase
 * orders and payables belong to the store; supplier returns belong to an outlet.
 */

use App\Domain\Core\Purchasing\Http\Controllers\Api\V1\PayableController;
use App\Domain\Core\Purchasing\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Domain\Core\Purchasing\Http\Controllers\Api\V1\PurchasingOptionsController;
use App\Domain\Core\Purchasing\Http\Controllers\Api\V1\SupplierController;
use App\Domain\Core\Purchasing\Http\Controllers\Api\V1\SupplierReturnController;
use Illuminate\Support\Facades\Route;

Route::apiResource('suppliers', SupplierController::class)->middleware('permission:suppliers-access');

// The forms and filters choose from these, also for a user who cannot manage them.
Route::get('purchasing/suppliers', [PurchasingOptionsController::class, 'suppliers'])
    ->middleware('permission:purchase-orders-access|purchase-orders-create|supplier-returns-access|supplier-returns-create|payables-access')->name('purchasing.suppliers');
Route::get('purchasing/products', [PurchasingOptionsController::class, 'products'])
    ->middleware('permission:purchase-orders-create|supplier-returns-create')->name('purchasing.products');

Route::prefix('purchase-orders')->name('purchase-orders.')->group(function () {
    // Receiving goods starts from an order.
    Route::middleware('permission:purchase-orders-access|goods-receivings-create')->group(function () {
        Route::get('/', [PurchaseOrderController::class, 'index'])->name('index');
        Route::get('{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('show');
    });
    Route::post('/', [PurchaseOrderController::class, 'store'])->middleware('permission:purchase-orders-create')->name('store');
    Route::middleware('permission:purchase-orders-update')->group(function () {
        Route::post('{purchaseOrder}/place', [PurchaseOrderController::class, 'place'])->name('place');
        Route::post('{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('cancel');
    });
});

Route::prefix('supplier-returns')->name('supplier-returns.')->group(function () {
    Route::get('/', [SupplierReturnController::class, 'index'])->middleware('permission:supplier-returns-access')->name('index');
    Route::post('/', [SupplierReturnController::class, 'store'])->middleware('permission:supplier-returns-create')->name('store');
    Route::get('{supplierReturn}', [SupplierReturnController::class, 'show'])->middleware('permission:supplier-returns-access')->name('show');
    Route::middleware('permission:supplier-returns-update')->group(function () {
        Route::post('{supplierReturn}/complete', [SupplierReturnController::class, 'complete'])->name('complete');
        Route::post('{supplierReturn}/cancel', [SupplierReturnController::class, 'cancel'])->name('cancel');
    });
});

Route::prefix('payables')->name('payables.')->group(function () {
    Route::middleware('permission:payables-access')->group(function () {
        Route::get('/', [PayableController::class, 'index'])->name('index');
        Route::post('/', [PayableController::class, 'store'])->name('store');
        Route::get('supplier-statement', [PayableController::class, 'supplierStatement'])->name('supplier-statement');
        Route::get('{payable}', [PayableController::class, 'show'])->name('show');
    });
    Route::middleware('permission:payables-pay')->group(function () {
        Route::get('bank-accounts', [PayableController::class, 'bankAccounts'])->name('bank-accounts');
        Route::post('{payable}/pay', [PayableController::class, 'pay'])->name('pay');
    });
});
