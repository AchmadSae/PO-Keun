<?php

/*
 * Core module routes (ADR-0001). Included from routes/tenant/web.php inside the
 * dashboard group, so every route keeps auth, verified, password.changed and its permission middleware.
 * Route names and URIs are a contract with the React pages (Ziggy) and must not change.
 */

use App\Domain\Core\Catalog\Http\Controllers\CategoryController;
use App\Domain\Core\Catalog\Http\Controllers\PriceListController;
use App\Domain\Core\Catalog\Http\Controllers\PricingRuleController;
use App\Domain\Core\Catalog\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

Route::resource('categories', CategoryController::class)
    ->except(['show'])
    ->middlewareFor('index', 'permission:categories-access')
    ->middlewareFor(['create', 'store'], 'permission:categories-create')
    ->middlewareFor(['edit', 'update'], 'permission:categories-edit')
    ->middlewareFor('destroy', 'permission:categories-delete');
Route::resource('products', ProductController::class)
    ->except(['show'])
    ->middlewareFor('index', 'permission:products-access')
    ->middlewareFor(['create', 'store'], 'permission:products-create')
    ->middlewareFor(['edit', 'update'], 'permission:products-edit')
    ->middlewareFor('destroy', 'permission:products-delete');
Route::resource('pricing-rules', PricingRuleController::class)
    ->except(['show'])
    ->middlewareFor('index', 'permission:pricing-rules-access')
    ->middlewareFor(['create', 'store'], 'permission:pricing-rules-create')
    ->middlewareFor(['edit', 'update'], 'permission:pricing-rules-update')
    ->middlewareFor('destroy', 'permission:pricing-rules-delete');
Route::post('pricing-rules/preview', [PricingRuleController::class, 'preview'])
    ->middleware('permission:pricing-rules-access')
    ->name('pricing-rules.preview');

Route::get('price-lists', [PriceListController::class, 'index'])
    ->middleware('permission:price-lists-access')
    ->name('price-lists.index');
Route::put('price-lists', [PriceListController::class, 'update'])
    ->middleware('permission:price-lists-edit')
    ->name('price-lists.update');
