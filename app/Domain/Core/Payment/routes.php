<?php

/*
 * Core module routes (ADR-0001). Included from routes/tenant/web.php inside the
 * dashboard group, so every route keeps auth, verified, password.changed and its permission middleware.
 * Route names and URIs are a contract with the React pages (Ziggy) and must not change.
 */

use App\Domain\Core\Payment\Http\Controllers\PaymentSettingController;
use Illuminate\Support\Facades\Route;

Route::get('/settings/payments', [PaymentSettingController::class, 'edit'])->middleware('permission:payment-settings-access')->name('settings.payments.edit');
Route::put('/settings/payments', [PaymentSettingController::class, 'update'])->middleware(['permission:payment-settings-update', 'step_up'])->name('settings.payments.update');

// settings bank accounts
Route::get('/settings/bank-accounts', [\App\Domain\Core\Payment\Http\Controllers\BankAccountController::class, 'index'])->middleware('permission:payment-settings-access')->name('settings.bank-accounts.index');
Route::get('/settings/bank-accounts/create', [\App\Domain\Core\Payment\Http\Controllers\BankAccountController::class, 'create'])->middleware('permission:payment-settings-update')->name('settings.bank-accounts.create');
Route::post('/settings/bank-accounts', [\App\Domain\Core\Payment\Http\Controllers\BankAccountController::class, 'store'])->middleware(['permission:payment-settings-update', 'step_up'])->name('settings.bank-accounts.store');
Route::get('/settings/bank-accounts/{bankAccount}/edit', [\App\Domain\Core\Payment\Http\Controllers\BankAccountController::class, 'edit'])->middleware('permission:payment-settings-update')->name('settings.bank-accounts.edit');
Route::put('/settings/bank-accounts/{bankAccount}', [\App\Domain\Core\Payment\Http\Controllers\BankAccountController::class, 'update'])->middleware(['permission:payment-settings-update', 'step_up'])->name('settings.bank-accounts.update');
Route::delete('/settings/bank-accounts/{bankAccount}', [\App\Domain\Core\Payment\Http\Controllers\BankAccountController::class, 'destroy'])->middleware(['permission:payment-settings-update', 'step_up'])->name('settings.bank-accounts.destroy');
Route::patch('/settings/bank-accounts/{bankAccount}/toggle', [\App\Domain\Core\Payment\Http\Controllers\BankAccountController::class, 'toggleActive'])->middleware(['permission:payment-settings-update', 'step_up'])->name('settings.bank-accounts.toggle');
Route::post('/settings/bank-accounts/order', [\App\Domain\Core\Payment\Http\Controllers\BankAccountController::class, 'updateOrder'])->middleware(['permission:payment-settings-update', 'step_up'])->name('settings.bank-accounts.order');
