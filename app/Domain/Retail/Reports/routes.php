<?php

/*
 * Retail module routes (ADR-0001). Included from routes/tenant/web.php inside the
 * dashboard group, so every route keeps auth, verified, password.changed and its permission middleware.
 * Route names and URIs are a contract with the React pages (Ziggy) and must not change.
 */

use App\Domain\Retail\Reports\Http\Controllers\RetailReportController;
use Illuminate\Support\Facades\Route;

Route::get('reports/retail', [RetailReportController::class, 'index'])->middleware('permission:retail-reports-access')->name('reports.retail.index');
