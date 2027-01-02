<?php

/*
 * Sales module routes of /api/v1 (ADR-0008). Included from routes/tenant/api_v1.php inside the
 * signed-in group with capability core.pos.checkout.
 */

use App\Domain\Core\Sales\Http\Controllers\Api\V1\CartController;
use App\Domain\Core\Sales\Http\Controllers\Api\V1\HeldCartController;
use App\Domain\Core\Sales\Http\Controllers\Api\V1\PosController;
use App\Domain\Core\Sales\Http\Controllers\Api\V1\SalesReturnController;
use App\Domain\Core\Sales\Http\Controllers\Api\V1\TransactionController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:transactions-access')->group(function () {
    Route::get('pos/context', [PosController::class, 'context'])->name('pos.context');
    Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::get('transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');

    // Selling needs an open shift (422 shift_required without one).
    Route::middleware('active_shift')->group(function () {
        Route::get('pos/products', [PosController::class, 'products'])->name('pos.products');
        Route::get('pos/products/lookup', [PosController::class, 'lookup'])->name('pos.products.lookup');

        Route::get('cart', [CartController::class, 'show'])->name('cart.show');
        Route::post('cart/items', [CartController::class, 'store'])->name('cart.items.store');
        Route::patch('cart/items/{cartItem}', [CartController::class, 'update'])->name('cart.items.update');
        Route::delete('cart/items/{cartItem}', [CartController::class, 'destroy'])->name('cart.items.destroy');
        Route::put('cart/order', [CartController::class, 'order'])->middleware('capability:fnb.table.manage')->name('cart.order');
        Route::post('cart/preview', [CartController::class, 'preview'])->name('cart.preview');

        Route::get('held-carts', [HeldCartController::class, 'index'])->name('held-carts.index');
        Route::post('held-carts', [HeldCartController::class, 'store'])->name('held-carts.store');
        Route::post('held-carts/{holdId}/resume', [HeldCartController::class, 'resume'])->name('held-carts.resume');
        Route::delete('held-carts/{holdId}', [HeldCartController::class, 'destroy'])->name('held-carts.destroy');

        Route::post('transactions', [TransactionController::class, 'store'])->name('transactions.store');
    });
});

Route::patch('transactions/{transaction}/confirm-payment', [TransactionController::class, 'confirmPayment'])
    ->middleware(['permission:transactions-confirm-payment', 'step_up'])
    ->name('transactions.confirm-payment');

Route::middleware('capability:core.returns.manage')->group(function () {
    Route::get('sales-returns', [SalesReturnController::class, 'index'])->middleware('permission:sales-returns-access')->name('sales-returns.index');
    Route::get('sales-returns/{salesReturn}', [SalesReturnController::class, 'show'])->middleware('permission:sales-returns-access')->name('sales-returns.show');
    Route::get('transactions/{transaction}/exchange-products', [SalesReturnController::class, 'exchangeProducts'])->middleware('permission:sales-returns-create')->name('sales-returns.exchange-products');
    Route::post('transactions/{transaction}/sales-returns', [SalesReturnController::class, 'store'])->middleware('permission:sales-returns-create')->name('sales-returns.store');
    Route::patch('sales-returns/{salesReturn}', [SalesReturnController::class, 'update'])->middleware('permission:sales-returns-create')->name('sales-returns.update');
    Route::post('sales-returns/{salesReturn}/complete', [SalesReturnController::class, 'complete'])->middleware(['permission:sales-returns-complete', 'active_shift'])->name('sales-returns.complete');
});
