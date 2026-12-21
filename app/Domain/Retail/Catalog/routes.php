<?php

/*
 * Retail module routes (ADR-0001, P5-01). Included from routes/tenant/web.php inside the
 * dashboard group, behind capability:retail.variant.manage, reusing the `products-*`
 * permissions since variant management is an extension of product management.
 */

use App\Domain\Retail\Catalog\Http\Controllers\ProductAttributeController;
use App\Domain\Retail\Catalog\Http\Controllers\ProductVariantController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:products-access')->group(function () {
    Route::get('product-attributes', [ProductAttributeController::class, 'index'])->name('product-attributes.index');
    Route::get('products/{product}/variants', [ProductVariantController::class, 'index'])->name('products.variants.index');
});

Route::middleware('permission:products-create')->group(function () {
    Route::post('product-attributes', [ProductAttributeController::class, 'store'])->name('product-attributes.store');
    Route::post('products/{product}/variants', [ProductVariantController::class, 'store'])->name('products.variants.store');
});

Route::middleware('permission:products-edit')->group(function () {
    Route::put('products/{product}/variants/{productVariant}', [ProductVariantController::class, 'update'])->name('products.variants.update');
});

Route::middleware('permission:products-delete')->group(function () {
    Route::delete('product-attributes/{productAttribute}', [ProductAttributeController::class, 'destroy'])->name('product-attributes.destroy');
    Route::delete('products/{product}/variants/{productVariant}', [ProductVariantController::class, 'destroy'])->name('products.variants.destroy');
});
