<?php

/*
 * Core module routes (ADR-0001). Included from routes/tenant/web.php inside the
 * dashboard group, so every route keeps auth, verified, password.changed and its permission middleware.
 * Route names and URIs are a contract with the React pages (Ziggy) and must not change.
 */

use App\Domain\Core\Customer\Http\Controllers\CrmCampaignController;
use App\Domain\Core\Customer\Http\Controllers\CrmReminderController;
use App\Domain\Core\Customer\Http\Controllers\CustomerController;
use App\Domain\Core\Customer\Http\Controllers\CustomerSegmentController;
use App\Domain\Core\Customer\Http\Controllers\CustomerVoucherController;
use App\Domain\Core\Customer\Http\Controllers\MemberController;
use Illuminate\Support\Facades\Route;

Route::resource('customers', CustomerController::class)
    ->middlewareFor(['index', 'show'], 'permission:customers-access')
    ->middlewareFor(['create', 'store'], 'permission:customers-create')
    ->middlewareFor(['edit', 'update'], 'permission:customers-edit')
    ->middlewareFor('destroy', 'permission:customers-delete');
Route::resource('members', MemberController::class)
    ->parameters(['members' => 'member'])
    ->except(['destroy'])
    ->middlewareFor(['index', 'show'], 'permission:customers-access')
    ->middlewareFor(['create', 'store'], 'permission:customers-create')
    ->middlewareFor(['edit', 'update'], 'permission:customers-edit');
Route::resource('customer-vouchers', CustomerVoucherController::class)
    ->except(['show'])
    ->middlewareFor('index', 'permission:customer-vouchers-access')
    ->middlewareFor(['create', 'store'], 'permission:customer-vouchers-create')
    ->middlewareFor(['edit', 'update'], 'permission:customer-vouchers-update')
    ->middlewareFor('destroy', 'permission:customer-vouchers-delete');
Route::resource('customer-segments', CustomerSegmentController::class)
    ->middlewareFor(['index', 'show'], 'permission:customer-segments-access')
    ->middlewareFor(['create', 'store'], 'permission:customer-segments-create')
    ->middlewareFor(['edit', 'update'], 'permission:customer-segments-update')
    ->middlewareFor('destroy', 'permission:customer-segments-delete');
Route::post('customer-segments/{customerSegment}/members', [CustomerSegmentController::class, 'storeMember'])
    ->middleware('permission:customer-segments-update')
    ->name('customer-segments.members.store');
Route::delete('customer-segments/{customerSegment}/members/{customer}', [CustomerSegmentController::class, 'destroyMember'])
    ->middleware('permission:customer-segments-update')
    ->name('customer-segments.members.destroy');
Route::resource('crm-campaigns', CrmCampaignController::class)
    ->middlewareFor(['index', 'show'], 'permission:crm-campaigns-access')
    ->middlewareFor(['create', 'store'], 'permission:crm-campaigns-create')
    ->middlewareFor(['edit', 'update'], 'permission:crm-campaigns-update')
    ->middlewareFor('destroy', 'permission:crm-campaigns-delete');
Route::post('crm-campaigns/{crmCampaign}/process', [CrmCampaignController::class, 'process'])
    ->middleware('permission:crm-campaigns-update')
    ->name('crm-campaigns.process');
Route::post('crm-campaigns/{crmCampaign}/cancel', [CrmCampaignController::class, 'cancel'])
    ->middleware('permission:crm-campaigns-update')
    ->name('crm-campaigns.cancel');
Route::post('crm-campaign-logs/{log}/mark-sent', [CrmCampaignController::class, 'markLogSent'])
    ->middleware('permission:crm-campaigns-update')
    ->name('crm-campaign-logs.mark-sent');
Route::post('crm-campaign-logs/{log}/skip', [CrmCampaignController::class, 'markLogSkipped'])
    ->middleware('permission:crm-campaigns-update')
    ->name('crm-campaign-logs.skip');
Route::get('crm-reminders', [CrmReminderController::class, 'index'])
    ->middleware('permission:crm-reminders-access')
    ->name('crm-reminders.index');

// route customer history
Route::get('/customers/{customer}/history', [CustomerController::class, 'getHistory'])->middleware('permission:transactions-access')->name('customers.history');
Route::put('/customers/{customer}/segments', [CustomerController::class, 'syncSegments'])->middleware('permission:customers-edit')->name('customers.segments.sync');
Route::match(['post', 'put'], '/customers/{customer}/upgrade-member', [CustomerController::class, 'upgradeToMember'])
    ->middleware('permission:customers-edit')
    ->name('customers.upgrade-member');

// route customer store via AJAX (no redirect)
Route::post('/customers/store-ajax', [CustomerController::class, 'storeAjax'])->middleware('permission:customers-create')->name('customers.storeAjax');

// receivables (nota barang)
Route::get('/receivables', [\App\Domain\Core\Customer\Http\Controllers\ReceivableController::class, 'index'])->middleware('permission:receivables-access')->name('receivables.index');
Route::get('/receivables/aging', [\App\Domain\Core\Customer\Http\Controllers\ReceivableController::class, 'aging'])->middleware('permission:receivables-access')->name('receivables.aging');
Route::get('/receivables/customer-statement', [\App\Domain\Core\Customer\Http\Controllers\ReceivableController::class, 'customerStatement'])->middleware('permission:receivables-access')->name('receivables.customer-statement');
Route::get('/receivables/{receivable}', [\App\Domain\Core\Customer\Http\Controllers\ReceivableController::class, 'show'])->middleware('permission:receivables-access')->name('receivables.show');
Route::patch('/receivables/{receivable}/collection-notes', [\App\Domain\Core\Customer\Http\Controllers\ReceivableController::class, 'updateCollectionNotes'])->middleware('permission:receivables-access')->name('receivables.collection-notes');
Route::post('/receivables/{receivable}/pay', [\App\Domain\Core\Customer\Http\Controllers\ReceivableController::class, 'pay'])->middleware('permission:receivables-pay')->name('receivables.pay');
Route::post('/receivables/{receivable}/share-campaign', [CrmCampaignController::class, 'shareReceivable'])->middleware('permission:crm-campaigns-create')->name('receivables.share-campaign');

// aging & reminders
Route::get('/aging', [\App\Domain\Core\Customer\Http\Controllers\AgingController::class, 'index'])->middleware('permission:receivables-access')->name('aging.index');
