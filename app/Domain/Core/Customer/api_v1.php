<?php

/*
 * Customer routes of /api/v1 (ADR-0008, P7-06.6). Included from routes/tenant/api_v1.php behind
 * capability:core.customer.manage, with the permissions of the dashboard. Customers belong to the
 * store; receivables and purchase history belong to an outlet.
 */

use App\Domain\Core\Customer\Http\Controllers\Api\V1\CrmCampaignController;
use App\Domain\Core\Customer\Http\Controllers\Api\V1\CustomerController;
use App\Domain\Core\Customer\Http\Controllers\Api\V1\CustomerSegmentController;
use App\Domain\Core\Customer\Http\Controllers\Api\V1\CustomerVoucherController;
use App\Domain\Core\Customer\Http\Controllers\Api\V1\MemberController;
use App\Domain\Core\Customer\Http\Controllers\Api\V1\ReceivableController;
use Illuminate\Support\Facades\Route;

// The POS, the reports and the voucher and segment forms choose a customer, also for a user who cannot manage them.
Route::get('customers/options', [CustomerController::class, 'options'])
    ->middleware('permission:customers-access|transactions-access|customer-vouchers-create|customer-vouchers-update|customer-segments-update|reports-access|profits-access')->name('customers.options');
Route::apiResource('customers', CustomerController::class)
    ->middlewareFor(['index', 'show'], 'permission:customers-access')
    ->middlewareFor('store', 'permission:customers-create')
    ->middlewareFor('update', 'permission:customers-edit')
    ->middlewareFor('destroy', 'permission:customers-delete');
Route::get('customers/{customer}/history', [CustomerController::class, 'history'])->middleware('permission:customers-access|transactions-access')->name('customers.history');
Route::middleware('permission:customers-edit')->group(function () {
    Route::put('customers/{customer}/membership', [CustomerController::class, 'membership'])->name('customers.membership');
    Route::put('customers/{customer}/segments', [CustomerController::class, 'syncSegments'])->name('customers.segments');
});

Route::get('members', [MemberController::class, 'index'])->middleware('permission:customers-access')->name('members.index');
Route::get('members/summary', [MemberController::class, 'summary'])->middleware('permission:customers-access')->name('members.summary');
Route::get('members/tiers', [MemberController::class, 'tiers'])->middleware('permission:customers-access|customers-create|customers-edit')->name('members.tiers');

Route::apiResource('customer-vouchers', CustomerVoucherController::class)
    ->middlewareFor(['index', 'show'], 'permission:customer-vouchers-access')
    ->middlewareFor('store', 'permission:customer-vouchers-create')
    ->middlewareFor('update', 'permission:customer-vouchers-update')
    ->middlewareFor('destroy', 'permission:customer-vouchers-delete');

Route::get('customer-segments/options', [CustomerSegmentController::class, 'options'])
    ->middleware('permission:customer-segments-access|customers-edit')->name('customer-segments.options');
Route::apiResource('customer-segments', CustomerSegmentController::class)
    ->middlewareFor(['index', 'show'], 'permission:customer-segments-access')
    ->middlewareFor('store', 'permission:customer-segments-create')
    ->middlewareFor('update', 'permission:customer-segments-update')
    ->middlewareFor('destroy', 'permission:customer-segments-delete');
Route::get('customer-segments/{customerSegment}/members', [CustomerSegmentController::class, 'members'])->middleware('permission:customer-segments-access')->name('customer-segments.members.index');
Route::middleware('permission:customer-segments-update')->group(function () {
    Route::post('customer-segments/{customerSegment}/members', [CustomerSegmentController::class, 'storeMember'])->name('customer-segments.members.store');
    Route::delete('customer-segments/{customerSegment}/members/{customer}', [CustomerSegmentController::class, 'destroyMember'])->name('customer-segments.members.destroy');
});

Route::get('crm-reminders', [CrmCampaignController::class, 'reminders'])->middleware('permission:crm-reminders-access')->name('crm-reminders.index');
Route::get('crm-campaigns/audience-options', [CrmCampaignController::class, 'audienceOptions'])
    ->middleware('permission:crm-campaigns-create|crm-campaigns-update')->name('crm-campaigns.audience-options');
Route::apiResource('crm-campaigns', CrmCampaignController::class)
    ->middlewareFor(['index', 'show'], 'permission:crm-campaigns-access')
    ->middlewareFor('store', 'permission:crm-campaigns-create')
    ->middlewareFor('update', 'permission:crm-campaigns-update')
    ->middlewareFor('destroy', 'permission:crm-campaigns-delete');
Route::get('crm-campaigns/{crmCampaign}/logs', [CrmCampaignController::class, 'logs'])
    ->middleware('permission:crm-campaigns-access|crm-reminders-access')->name('crm-campaigns.logs');
Route::middleware('permission:crm-campaigns-update')->group(function () {
    Route::post('crm-campaigns/{crmCampaign}/process', [CrmCampaignController::class, 'process'])->name('crm-campaigns.process');
    Route::post('crm-campaigns/{crmCampaign}/cancel', [CrmCampaignController::class, 'cancel'])->name('crm-campaigns.cancel');
    Route::post('crm-campaign-logs/{log}/mark-sent', [CrmCampaignController::class, 'markSent'])->name('crm-campaign-logs.mark-sent');
    Route::post('crm-campaign-logs/{log}/skip', [CrmCampaignController::class, 'skip'])->name('crm-campaign-logs.skip');
});
Route::middleware('permission:crm-campaigns-create')->group(function () {
    Route::post('transactions/{transaction}/share-campaign', [CrmCampaignController::class, 'shareTransaction'])->name('transactions.share-campaign');
    Route::post('receivables/{receivable}/share-campaign', [CrmCampaignController::class, 'shareReceivable'])->name('receivables.share-campaign');
});

Route::prefix('receivables')->name('receivables.')->group(function () {
    Route::middleware('permission:receivables-access')->group(function () {
        Route::get('/', [ReceivableController::class, 'index'])->name('index');
        Route::get('aging', [ReceivableController::class, 'aging'])->name('aging');
        Route::get('customer-statement', [ReceivableController::class, 'customerStatement'])->name('customer-statement');
        Route::get('{receivable}', [ReceivableController::class, 'show'])->name('show');
        Route::patch('{receivable}/collection-notes', [ReceivableController::class, 'updateCollectionNotes'])->name('collection-notes');
    });
    Route::middleware('permission:receivables-pay')->group(function () {
        Route::get('bank-accounts', [ReceivableController::class, 'bankAccounts'])->name('bank-accounts');
        Route::post('{receivable}/pay', [ReceivableController::class, 'pay'])->name('pay');
    });
});
