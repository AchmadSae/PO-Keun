<?php

/*
 * Retail catalog routes of /api/v1 (ADR-0008, P7-06.4), required by routes/tenant/api_v1.php.
 * Same capabilities and `products-*` permissions as the dashboard.
 */

use App\Domain\Retail\Catalog\Http\Controllers\Api\V1\ProductAttributeController;
use App\Domain\Retail\Catalog\Http\Controllers\Api\V1\ProductUnitController;
use App\Domain\Retail\Catalog\Http\Controllers\Api\V1\ProductVariantController;
use Illuminate\Support\Facades\Route;

Route::middleware('capability:retail.variant.manage')->group(function () {
    Route::get('product-attributes', [ProductAttributeController::class, 'index'])->middleware('permission:products-access')->name('product-attributes.index');
    Route::post('product-attributes', [ProductAttributeController::class, 'store'])->middleware('permission:products-create')->name('product-attributes.store');
    Route::delete('product-attributes/{productAttribute}', [ProductAttributeController::class, 'destroy'])->middleware('permission:products-delete')->name('product-attributes.destroy');

    Route::prefix('products/{product}/variants')->name('products.variants.')->group(function () {
        Route::get('/', [ProductVariantController::class, 'index'])->middleware('permission:products-access')->name('index');
        Route::post('/', [ProductVariantController::class, 'store'])->middleware('permission:products-create')->name('store');
        Route::put('{productVariant}', [ProductVariantController::class, 'update'])->middleware('permission:products-edit')->name('update');
        Route::delete('{productVariant}', [ProductVariantController::class, 'destroy'])->middleware('permission:products-delete')->name('destroy');
    });
});

Route::middleware('capability:retail.uom.manage')->prefix('products/{product}/units')->name('products.units.')->group(function () {
    Route::get('/', [ProductUnitController::class, 'index'])->middleware('permission:products-access')->name('index');
    Route::post('/', [ProductUnitController::class, 'store'])->middleware('permission:products-create')->name('store');
    Route::put('{productUnit}', [ProductUnitController::class, 'update'])->middleware('permission:products-edit')->name('update');
    Route::delete('{productUnit}', [ProductUnitController::class, 'destroy'])->middleware('permission:products-delete')->name('destroy');
});
