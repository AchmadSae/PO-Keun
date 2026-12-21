<?php

/*
 * Reservation dashboard routes (ADR-0001, P4-06). Included from routes/tenant/web.php inside
 * the dashboard group, behind capability:fnb.reservation.manage, so every route also keeps
 * auth, verified, password.changed and outlet. Route names and URIs are a contract with the
 * React page (Ziggy) and must not change.
 */

use App\Domain\Fnb\Http\Controllers\ReservationController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:reservations-access')->group(function () {
    Route::get('reservations', [ReservationController::class, 'index'])->name('reservations.index');
    Route::post('reservations', [ReservationController::class, 'store'])
        ->middleware('permission:reservations-create')
        ->name('reservations.store');
    Route::patch('reservations/{fnbReservation}/status', [ReservationController::class, 'updateStatus'])
        ->middleware('permission:reservations-update')
        ->name('reservations.status.update');
});
