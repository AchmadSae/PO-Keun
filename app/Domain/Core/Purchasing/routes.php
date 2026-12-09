<?php

/*
 * Core module routes (ADR-0001). Included from routes/tenant/web.php inside the
 * dashboard group, so every route keeps auth, verified, password.changed and its permission middleware.
 * Route names and URIs are a contract with the React pages (Ziggy) and must not change.
 */

use App\Domain\Core\Purchasing\Http\Controllers\PurchaseOrderController;
use App\Domain\Core\Purchasing\Http\Controllers\SupplierReturnController;
use Illuminate\Support\Facades\Route;

// route purchase orders
Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->middleware('permission:purchase-orders-access')->name('purchase-orders.index');
Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->middleware('permission:purchase-orders-create')->name('purchase-orders.create');
Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->middleware('permission:purchase-orders-create')->name('purchase-orders.store');
Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->middleware('permission:purchase-orders-access')->name('purchase-orders.show');
Route::post('/purchase-orders/{purchaseOrder}/place', [PurchaseOrderController::class, 'placeOrder'])->middleware('permission:purchase-orders-update')->name('purchase-orders.place');
Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->middleware('permission:purchase-orders-update')->name('purchase-orders.cancel');

// route supplier returns
Route::get('/supplier-returns', [SupplierReturnController::class, 'index'])->middleware('permission:supplier-returns-access')->name('supplier-returns.index');
Route::get('/supplier-returns/create', [SupplierReturnController::class, 'create'])->middleware('permission:supplier-returns-create')->name('supplier-returns.create');
Route::post('/supplier-returns', [SupplierReturnController::class, 'store'])->middleware('permission:supplier-returns-create')->name('supplier-returns.store');
Route::get('/supplier-returns/{supplierReturn}', [SupplierReturnController::class, 'show'])->middleware('permission:supplier-returns-access')->name('supplier-returns.show');
Route::post('/supplier-returns/{supplierReturn}/complete', [SupplierReturnController::class, 'complete'])->middleware('permission:supplier-returns-update')->name('supplier-returns.complete');
Route::post('/supplier-returns/{supplierReturn}/cancel', [SupplierReturnController::class, 'cancel'])->middleware('permission:supplier-returns-update')->name('supplier-returns.cancel');

// suppliers & payables
Route::get('/suppliers', [\App\Domain\Core\Purchasing\Http\Controllers\SupplierController::class, 'index'])->middleware('permission:suppliers-access')->name('suppliers.index');
Route::post('/suppliers', [\App\Domain\Core\Purchasing\Http\Controllers\SupplierController::class, 'store'])->middleware('permission:suppliers-access')->name('suppliers.store');
Route::put('/suppliers/{supplier}', [\App\Domain\Core\Purchasing\Http\Controllers\SupplierController::class, 'update'])->middleware('permission:suppliers-access')->name('suppliers.update');
Route::delete('/suppliers/{supplier}', [\App\Domain\Core\Purchasing\Http\Controllers\SupplierController::class, 'destroy'])->middleware('permission:suppliers-access')->name('suppliers.destroy');
Route::get('/payables', [\App\Domain\Core\Purchasing\Http\Controllers\PayableController::class, 'index'])->middleware('permission:payables-access')->name('payables.index');
Route::post('/payables', [\App\Domain\Core\Purchasing\Http\Controllers\PayableController::class, 'store'])->middleware('permission:payables-access')->name('payables.store');
Route::get('/payables/supplier-statement', [\App\Domain\Core\Purchasing\Http\Controllers\PayableController::class, 'supplierStatement'])->middleware('permission:payables-access')->name('payables.supplier-statement');
Route::get('/payables/{payable}', [\App\Domain\Core\Purchasing\Http\Controllers\PayableController::class, 'show'])->middleware('permission:payables-access')->name('payables.show');
Route::post('/payables/{payable}/pay', [\App\Domain\Core\Purchasing\Http\Controllers\PayableController::class, 'pay'])->middleware('permission:payables-pay')->name('payables.pay');
