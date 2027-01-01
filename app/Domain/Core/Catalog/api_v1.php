<?php

/*
 * Catalog routes of /api/v1 (ADR-0008, P7-06.4). Included from routes/tenant/api_v1.php behind
 * capability:core.catalog.manage, with the permissions of the dashboard.
 */

use App\Domain\Core\Catalog\Http\Controllers\Api\V1\CategoryController;
use App\Domain\Core\Catalog\Http\Controllers\Api\V1\PriceListController;
use App\Domain\Core\Catalog\Http\Controllers\Api\V1\PricingRuleController;
use App\Domain\Core\Catalog\Http\Controllers\Api\V1\ProductController;
use Illuminate\Support\Facades\Route;

// The product form lists the categories, also for a user who cannot manage them.
Route::apiResource('categories', CategoryController::class)
    ->middlewareFor('index', 'permission:categories-access|products-access|products-create|products-edit')
    ->middlewareFor('show', 'permission:categories-access|categories-edit')
    ->middlewareFor('store', 'permission:categories-create')
    ->middlewareFor('update', 'permission:categories-edit')
    ->middlewareFor('destroy', 'permission:categories-delete');
Route::apiResource('products', ProductController::class)
    ->middlewareFor('index', 'permission:products-access')
    ->middlewareFor('show', 'permission:products-access|products-edit')
    ->middlewareFor('store', 'permission:products-create')
    ->middlewareFor('update', 'permission:products-edit')
    ->middlewareFor('destroy', 'permission:products-delete');

Route::prefix('pricing-rules')->name('pricing-rules.')->group(function () {
    Route::middleware('permission:pricing-rules-create|pricing-rules-update')->group(function () {
        Route::get('options', [PricingRuleController::class, 'options'])->name('options');
        Route::get('products', [PricingRuleController::class, 'products'])->name('products');
    });
    Route::post('preview', [PricingRuleController::class, 'preview'])->middleware('permission:pricing-rules-access')->name('preview');
});
Route::apiResource('pricing-rules', PricingRuleController::class)
    ->middlewareFor('index', 'permission:pricing-rules-access')
    ->middlewareFor('show', 'permission:pricing-rules-access|pricing-rules-update')
    ->middlewareFor('store', 'permission:pricing-rules-create')
    ->middlewareFor('update', 'permission:pricing-rules-update')
    ->middlewareFor('destroy', 'permission:pricing-rules-delete');

Route::get('price-lists', [PriceListController::class, 'index'])->middleware('permission:price-lists-access')->name('price-lists.index');
Route::put('price-lists', [PriceListController::class, 'update'])->middleware('permission:price-lists-edit')->name('price-lists.update');
