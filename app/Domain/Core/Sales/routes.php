<?php

/*
 * Core module routes (ADR-0001). Included from routes/tenant/web.php inside the
 * dashboard group, so every route keeps auth, verified, password.changed and its permission middleware.
 * Route names and URIs are a contract with the React pages (Ziggy) and must not change.
 */

use App\Domain\Core\Customer\Http\Controllers\CrmCampaignController;
use App\Domain\Core\Sales\Http\Controllers\Reports\AdvancedSalesInsightsController;
use App\Domain\Core\Sales\Http\Controllers\Reports\ProfitReportController;
use App\Domain\Core\Sales\Http\Controllers\Reports\SalesReportController;
use App\Domain\Core\Sales\Http\Controllers\SalesReturnController;
use App\Domain\Core\Sales\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

// route transaction
Route::get('/transactions', [TransactionController::class, 'index'])->middleware('permission:transactions-access')->name('transactions.index');

// route transaction searchProduct
Route::post('/transactions/searchProduct', [TransactionController::class, 'searchProduct'])->middleware(['permission:transactions-access', 'active_shift'])->name('transactions.searchProduct');

// route transaction addToCart
Route::post('/transactions/addToCart', [TransactionController::class, 'addToCart'])->middleware(['permission:transactions-access', 'active_shift'])->name('transactions.addToCart');

// route transaction destroyCart
Route::delete('/transactions/{cart_id}/destroyCart', [TransactionController::class, 'destroyCart'])->middleware(['permission:transactions-access', 'active_shift'])->name('transactions.destroyCart');

// route transaction updateCart
Route::patch('/transactions/{cart_id}/updateCart', [TransactionController::class, 'updateCart'])->middleware(['permission:transactions-access', 'active_shift'])->name('transactions.updateCart');
Route::post('/transactions/pricing-preview', [TransactionController::class, 'previewPricing'])->middleware(['permission:transactions-access', 'active_shift'])->name('transactions.pricing-preview');

// route hold transaction
Route::post('/transactions/hold', [TransactionController::class, 'holdCart'])->middleware(['permission:transactions-access', 'active_shift'])->name('transactions.hold');
Route::post('/transactions/{holdId}/resume', [TransactionController::class, 'resumeCart'])->middleware(['permission:transactions-access', 'active_shift'])->name('transactions.resume');
Route::delete('/transactions/{holdId}/clearHold', [TransactionController::class, 'clearHold'])->middleware(['permission:transactions-access', 'active_shift'])->name('transactions.clearHold');
Route::get('/transactions/held', [TransactionController::class, 'getHeldCarts'])->middleware(['permission:transactions-access', 'active_shift'])->name('transactions.held');

// route transaction store
Route::post('/transactions/store', [TransactionController::class, 'store'])->middleware(['permission:transactions-access', 'active_shift'])->name('transactions.store');
Route::get('/transactions/{invoice}/print', [TransactionController::class, 'print'])->middleware('permission:transactions-access')->name('transactions.print');
Route::get('/transactions/history', [TransactionController::class, 'history'])->middleware('permission:transactions-access')->name('transactions.history');
Route::post('/transactions/{transaction}/share-campaign', [CrmCampaignController::class, 'shareTransaction'])->middleware('permission:crm-campaigns-create')->name('transactions.share-campaign');
Route::get('/transactions/history/{transaction}/sales-return/create', [SalesReturnController::class, 'create'])->middleware(['permission:sales-returns-create', 'capability:core.returns.manage'])->name('sales-returns.create');
Route::post('/transactions/history/{transaction}/sales-return', [SalesReturnController::class, 'store'])->middleware(['permission:sales-returns-create', 'capability:core.returns.manage'])->name('sales-returns.store');
Route::get('/sales-returns', [SalesReturnController::class, 'index'])->middleware(['permission:sales-returns-access', 'capability:core.returns.manage'])->name('sales-returns.index');
Route::get('/sales-returns/{salesReturn}', [SalesReturnController::class, 'show'])->middleware(['permission:sales-returns-access', 'capability:core.returns.manage'])->name('sales-returns.show');
Route::patch('/sales-returns/{salesReturn}', [SalesReturnController::class, 'update'])->middleware(['permission:sales-returns-create', 'capability:core.returns.manage'])->name('sales-returns.update');
Route::post('/sales-returns/{salesReturn}/complete', [SalesReturnController::class, 'complete'])->middleware(['permission:sales-returns-complete', 'capability:core.returns.manage'])->name('sales-returns.complete');

// confirm payment for bank transfer
Route::patch('/transactions/{transaction}/confirm-payment', [TransactionController::class, 'confirmPayment'])->middleware(['permission:transactions-confirm-payment', 'step_up'])->name('transactions.confirm-payment');

// reports
Route::get('/reports/sales', [SalesReportController::class, 'index'])->middleware(['permission:reports-access', 'capability:core.reports.view'])->name('reports.sales.index');
Route::get('/reports/profits', [ProfitReportController::class, 'index'])->middleware(['permission:profits-access', 'capability:core.reports.view'])->name('reports.profits.index');
Route::get('/reports/insights', [AdvancedSalesInsightsController::class, 'index'])->middleware(['permission:reports-access', 'capability:core.reports.view'])->name('reports.insights.index');
