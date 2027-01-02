<?php

/*
 * Payment settings routes of /api/v1 (ADR-0008, P7-06.7). Included from routes/tenant/api_v1.php
 * behind capability:core.pos.checkout. Changes need a recent password confirmation (423 without one).
 */

use App\Domain\Core\Payment\Http\Controllers\Api\V1\BankAccountController;
use App\Domain\Core\Payment\Http\Controllers\Api\V1\PaymentSettingController;
use Illuminate\Support\Facades\Route;

Route::prefix('settings')->name('settings.')->group(function () {
    Route::middleware('permission:payment-settings-access')->group(function () {
        Route::get('payments', [PaymentSettingController::class, 'show'])->name('payments');
        Route::get('bank-accounts', [BankAccountController::class, 'index'])->name('bank-accounts.index');
        Route::get('bank-accounts/{bankAccount}', [BankAccountController::class, 'show'])->name('bank-accounts.show');
    });
    Route::middleware(['permission:payment-settings-update', 'step_up'])->group(function () {
        Route::put('payments', [PaymentSettingController::class, 'update'])->name('payments.update');
        Route::post('bank-accounts', [BankAccountController::class, 'store'])->name('bank-accounts.store');
        Route::put('bank-accounts/order', [BankAccountController::class, 'reorder'])->name('bank-accounts.order');
        Route::put('bank-accounts/{bankAccount}', [BankAccountController::class, 'update'])->name('bank-accounts.update');
        Route::patch('bank-accounts/{bankAccount}/toggle', [BankAccountController::class, 'toggle'])->name('bank-accounts.toggle');
        Route::delete('bank-accounts/{bankAccount}', [BankAccountController::class, 'destroy'])->name('bank-accounts.destroy');
    });
});
