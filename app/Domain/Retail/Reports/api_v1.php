<?php

/*
 * Retail report routes of /api/v1 (ADR-0008, P7-06.7). Included from routes/tenant/api_v1.php
 * behind capability:retail.reports.view.
 */

use App\Domain\Retail\Reports\Http\Controllers\Api\V1\RetailReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:retail-reports-access')->prefix('reports/retail')->name('reports.retail.')->group(function () {
    Route::get('/', [RetailReportController::class, 'show'])->name('show');
    Route::get('items', [RetailReportController::class, 'items'])->name('items');
});
