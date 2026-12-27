<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => config('security.auth.public_registration'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard/access', function () {
    return Inertia::render('Dashboard/Access');
})->middleware(['auth', 'verified'])->name('dashboard.access');

// Public share routes (no login)
Route::get('/share/transactions/{invoice}', [DocumentController::class, 'publicInvoice'])
    ->name('transactions.public');

// Public QR menu page (no login, P4-01)
require app_path('Domain/Fnb/routes.php');

Route::group(['prefix' => 'dashboard', 'middleware' => ['auth', 'verified', 'password.changed', 'outlet', 'subscription']], function () {
    Route::get('/', [DashboardController::class, 'index'])->middleware(['auth', 'verified', 'permission:dashboard-access'])->name('dashboard');
    Route::get('/permissions', [PermissionController::class, 'index'])->middleware('permission:permissions-access')->name('permissions.index');
    // roles route
    Route::resource('/roles', RoleController::class)
        ->except(['create', 'edit', 'show'])
        ->middlewareFor('index', 'permission:roles-access')
        ->middlewareFor('store', ['permission:roles-create', 'step_up'])
        ->middlewareFor('update', ['permission:roles-update', 'step_up'])
        ->middlewareFor('destroy', ['permission:roles-delete', 'step_up']);
    // users route
    Route::resource('/users', UserController::class)
        ->except('show')
        ->middlewareFor('index', 'permission:users-access')
        ->middlewareFor(['create', 'store'], 'permission:users-create')
        ->middlewareFor('store', ['permission:users-create', 'step_up'])
        ->middlewareFor(['edit', 'update'], 'permission:users-update')
        ->middlewareFor('update', ['permission:users-update', 'step_up'])
        ->middlewareFor('destroy', ['permission:users-delete', 'step_up']);
    Route::post('/notifications/low-stock/read', [NotificationController::class, 'markLowStockRead'])->name('notifications.stock.read');
    Route::post('/notifications/low-stock/read-all', [NotificationController::class, 'markAllLowStockRead'])->name('notifications.stock.readAll');
    Route::get('/regions/regencies', [RegionController::class, 'regencies'])->name('regions.regencies');
    Route::get('/regions/districts', [RegionController::class, 'districts'])->name('regions.districts');
    Route::get('/regions/villages', [RegionController::class, 'villages'])->name('regions.villages');

    // Subscription status page: reachable while the subscription gate redirects everything else here (P6-03).
    require app_path('Domain/Platform/dashboard.php');

    require app_path('Domain/Core/Outlet/routes.php');

    Route::middleware('capability:core.catalog.manage')->group(app_path('Domain/Core/Catalog/routes.php'));

    Route::middleware('capability:retail.variant.manage')->group(app_path('Domain/Retail/Catalog/routes.php'));

    Route::middleware('capability:retail.uom.manage')->group(app_path('Domain/Retail/Catalog/units.php'));

    Route::middleware('capability:retail.reports.view')->group(app_path('Domain/Retail/Reports/routes.php'));

    Route::middleware('capability:fnb.modifier.manage')->group(app_path('Domain/Fnb/dashboard.php'));

    Route::middleware('capability:fnb.table.manage')->group(app_path('Domain/Fnb/tables.php'));

    Route::middleware('capability:fnb.kitchen.manage')->group(app_path('Domain/Fnb/kitchen.php'));

    Route::middleware('capability:fnb.reservation.manage')->group(app_path('Domain/Fnb/reservation.php'));

    Route::middleware('capability:core.inventory.manage')->group(app_path('Domain/Core/Inventory/routes.php'));

    Route::middleware('capability:core.reports.view')->group(app_path('Domain/Core/Audit/routes.php'));

    Route::middleware('capability:core.pos.checkout')->group(app_path('Domain/Core/Cashier/routes.php'));

    Route::middleware('capability:core.customer.manage')->group(app_path('Domain/Core/Customer/routes.php'));

    Route::middleware('capability:core.pos.checkout')->group(app_path('Domain/Core/Sales/routes.php'));

    Route::middleware('capability:core.purchasing.manage')->group(app_path('Domain/Core/Purchasing/routes.php'));

    // pdf documents
    Route::get('/documents/transactions/{invoice}/pdf/invoice', [DocumentController::class, 'invoice'])->middleware(['permission:transactions-access', 'capability:core.pos.checkout'])->name('pdf.transactions.invoice');
    Route::get('/documents/transactions/{invoice}/pdf/receipt/{size?}', [DocumentController::class, 'receipt'])->middleware(['permission:transactions-access', 'capability:core.pos.checkout'])->name('pdf.transactions.receipt');
    Route::get('/documents/transactions/{invoice}/pdf/shipping', [DocumentController::class, 'shipping'])->middleware(['permission:transactions-access', 'capability:core.pos.checkout'])->name('pdf.transactions.shipping');
    Route::get('/documents/receivables/{receivable}/pdf', [DocumentController::class, 'receivable'])->middleware(['permission:receivables-access', 'capability:core.customer.manage'])->name('pdf.receivables.show');
    Route::get('/documents/payables/{payable}/pdf', [DocumentController::class, 'payable'])->middleware(['permission:payables-access', 'capability:core.purchasing.manage'])->name('pdf.payables.show');

    Route::middleware('capability:core.pos.checkout')->group(app_path('Domain/Core/Payment/routes.php'));

    require app_path('Domain/Core/Settings/routes.php');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
