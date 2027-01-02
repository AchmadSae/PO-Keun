<?php

/*
 * Audit log routes of /api/v1 (ADR-0008, P7-06.7). Included from routes/tenant/api_v1.php behind
 * capability:core.reports.view. Entries belong to the store, not to an outlet.
 */

use App\Domain\Core\Audit\Http\Controllers\Api\V1\AuditLogController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:audit-logs-access')->prefix('audit-logs')->name('audit-logs.')->group(function () {
    Route::get('/', [AuditLogController::class, 'index'])->name('index');
    Route::get('options', [AuditLogController::class, 'options'])->name('options');
    Route::get('{auditLog}', [AuditLogController::class, 'show'])->name('show');
});
