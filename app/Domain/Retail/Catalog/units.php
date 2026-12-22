<?php

/*
 * Retail product-unit routes (ADR-0001, P5-02). Included from routes/tenant/web.php inside the
 * dashboard group, behind capability:retail.uom.manage, reusing the `products-*` permissions
 * since unit management is an extension of product management.
 */

use App\Domain\Retail\Catalog\Http\Controllers\ProductUnitController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:products-access')->group(function () {
    Route::get('products/{product}/units', [ProductUnitController::class, 'index'])->name('products.units.index');
});

Route::middleware('permission:products-create')->group(function () {
    Route::post('products/{product}/units', [ProductUnitController::class, 'store'])->name('products.units.store');
});

Route::middleware('permission:products-edit')->group(function () {
    Route::put('products/{product}/units/{productUnit}', [ProductUnitController::class, 'update'])->name('products.units.update');
});

Route::middleware('permission:products-delete')->group(function () {
    Route::delete('products/{product}/units/{productUnit}', [ProductUnitController::class, 'destroy'])->name('products.units.destroy');
});
