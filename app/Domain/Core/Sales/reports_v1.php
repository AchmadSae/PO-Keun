<?php

/*
 * Report routes of /api/v1 (ADR-0008, P7-06.7). Included from routes/tenant/api_v1.php behind
 * capability:core.pos.checkout and capability:core.reports.view, like the dashboard reports.
 */

use App\Domain\Core\Sales\Http\Controllers\Api\V1\ReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('reports')->name('reports.')->group(function () {
    Route::get('options', [ReportController::class, 'options'])->middleware('permission:reports-access|profits-access|retail-reports-access')->name('options');
    Route::middleware('permission:reports-access')->group(function () {
        Route::get('sales', [ReportController::class, 'sales'])->name('sales');
        Route::get('sales/transactions', [ReportController::class, 'salesTransactions'])->name('sales.transactions');
        Route::get('insights', [ReportController::class, 'insights'])->name('insights');
    });
    Route::middleware('permission:profits-access')->group(function () {
        Route::get('profits', [ReportController::class, 'profits'])->name('profits');
        Route::get('profits/transactions', [ReportController::class, 'profitTransactions'])->name('profits.transactions');
    });
});
