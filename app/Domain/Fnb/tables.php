<?php

/*
 * F&B table and QR management (P6-11). Included from routes/tenant/web.php inside the
 * dashboard group, behind capability:fnb.table.manage, so every route also keeps auth,
 * verified, password.changed, outlet and subscription.
 */

use App\Domain\Fnb\Http\Controllers\TableController;
use Illuminate\Support\Facades\Route;

Route::get('/tables', [TableController::class, 'index'])->middleware('permission:tables-access')->name('tables.index');
Route::post('/tables', [TableController::class, 'store'])->middleware('permission:tables-create')->name('tables.store');
Route::put('/tables/{table}', [TableController::class, 'update'])->middleware('permission:tables-update')->name('tables.update');
Route::post('/tables/{table}/deactivate', [TableController::class, 'deactivate'])->middleware('permission:tables-update')->name('tables.deactivate');
Route::post('/tables/{table}/activate', [TableController::class, 'activate'])->middleware('permission:tables-update')->name('tables.activate');
Route::post('/tables/{table}/regenerate-qr', [TableController::class, 'regenerateQr'])->middleware('permission:tables-update')->name('tables.regenerate-qr');
Route::get('/tables/{table}/qr', [TableController::class, 'qr'])->middleware('permission:tables-access')->name('tables.qr');
