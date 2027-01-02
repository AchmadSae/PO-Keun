<?php

/*
|--------------------------------------------------------------------------
| Tenant API v1 (/api/v1/*, ADR-0008)
|--------------------------------------------------------------------------
|
| The API of the separate frontend, loaded by routes/tenant.php with the "api.v1" group: session,
| CSRF, tenant from the host, JSON only. Route names start with "api.v1.". Module routes live in
| the module's api_v1.php and are required here.
|
*/

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\RegionController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\DocumentController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->name('auth.')->group(function () {
    Route::get('form', [AuthController::class, 'form'])->name('form');
    Route::post('login', [AuthController::class, 'login'])->middleware('bot.guard')->name('login');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware(['bot.guard', 'throttle:forgot-password'])->name('forgot-password');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:forgot-password')->name('reset-password');

    // Open to every signed-in user: also with a one-time password or without a subscription.
    Route::middleware('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::put('password', [AuthController::class, 'changePassword'])->name('password');
        Route::post('confirm-password', [AuthController::class, 'confirmPassword'])->name('confirm-password');
    });
});

Route::prefix('public')->name('public.')->group(app_path('Domain/Fnb/public_v1.php'));

// The client asks this first, and it must answer for the states it has to react to.
Route::get('me', MeController::class)->middleware(['auth', 'outlet'])->name('me');

Route::middleware(['auth', 'verified', 'password.changed', 'outlet'])->group(function () {
    // Like the dashboard profile page, reachable without a subscription.
    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('subscription', SubscriptionController::class)->name('subscription.show');

    Route::middleware('subscription')->group(function () {
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/low-stock/read', [NotificationController::class, 'readLowStock'])->name('notifications.stock.read');
        Route::post('notifications/low-stock/read-all', [NotificationController::class, 'readAllLowStock'])->name('notifications.stock.read-all');

        Route::prefix('regions')->name('regions.')->group(function () {
            Route::get('provinces', [RegionController::class, 'provinces'])->name('provinces');
            Route::get('regencies', [RegionController::class, 'regencies'])->name('regencies');
            Route::get('districts', [RegionController::class, 'districts'])->name('districts');
            Route::get('villages', [RegionController::class, 'villages'])->name('villages');
        });

        Route::get('dashboard', DashboardController::class)->middleware('permission:dashboard-access')->name('dashboard');

        // Changes to who may do what need a recent password confirmation (423 without one).
        Route::get('permissions', [RoleController::class, 'permissions'])->middleware('permission:permissions-access|roles-access')->name('permissions.index');
        Route::get('roles/options', [RoleController::class, 'options'])->middleware('permission:roles-access|users-create|users-update')->name('roles.options');
        Route::apiResource('roles', RoleController::class)
            ->middlewareFor(['index', 'show'], 'permission:roles-access')
            ->middlewareFor('store', ['permission:roles-create', 'step_up'])
            ->middlewareFor('update', ['permission:roles-update', 'step_up'])
            ->middlewareFor('destroy', ['permission:roles-delete', 'step_up']);
        // One user per request, unlike users.destroy of the dashboard.
        Route::apiResource('users', UserController::class)
            ->where(['user' => '[0-9]{1,18}'])
            ->middlewareFor(['index', 'show'], 'permission:users-access')
            ->middlewareFor('store', ['permission:users-create', 'step_up'])
            ->middlewareFor('update', ['permission:users-update', 'step_up'])
            ->middlewareFor('destroy', ['permission:users-delete', 'step_up']);

        require app_path('Domain/Core/Outlet/api_v1.php');
        require app_path('Domain/Core/Settings/api_v1.php');

        Route::middleware('capability:core.reports.view')->group(app_path('Domain/Core/Audit/api_v1.php'));
        Route::middleware('capability:retail.reports.view')->group(app_path('Domain/Retail/Reports/api_v1.php'));

        Route::middleware('capability:core.catalog.manage')->group(app_path('Domain/Core/Catalog/api_v1.php'));
        require app_path('Domain/Retail/Catalog/api_v1.php');

        Route::middleware('capability:core.customer.manage')->group(function () {
            require app_path('Domain/Core/Customer/api_v1.php');

            Route::get('documents/receivables/{receivable}', [DocumentController::class, 'receivable'])->middleware('permission:receivables-access')->name('documents.receivables');
        });

        Route::middleware('capability:core.inventory.manage')->group(app_path('Domain/Core/Inventory/api_v1.php'));
        Route::middleware('capability:core.purchasing.manage')->group(function () {
            require app_path('Domain/Core/Purchasing/api_v1.php');

            Route::get('documents/payables/{payable}', [DocumentController::class, 'payable'])->middleware('permission:payables-access')->name('documents.payables');
        });

        require app_path('Domain/Fnb/api_v1.php');

        Route::middleware('capability:core.pos.checkout')->group(function () {
            require app_path('Domain/Core/Cashier/api_v1.php');
            require app_path('Domain/Core/Sales/api_v1.php');
            require app_path('Domain/Core/Payment/api_v1.php');

            Route::middleware('capability:core.reports.view')->group(app_path('Domain/Core/Sales/reports_v1.php'));

            // The PDFs of the dashboard, under /api/v1 because the proxy serves the rest from the frontend (ADR-0008 §1).
            Route::prefix('documents/transactions/{invoice}')->middleware('permission:transactions-access')->name('documents.transactions.')->group(function () {
                Route::get('invoice', [DocumentController::class, 'invoice'])->name('invoice');
                Route::get('receipt/{size?}', [DocumentController::class, 'receipt'])->name('receipt');
                Route::get('shipping', [DocumentController::class, 'shipping'])->name('shipping');
            });
        });
    });
});
