<?php

namespace App\Providers;

use App\Support\ProductionSecurityBaseline;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerMorphMap();

        $issues = ProductionSecurityBaseline::issues();

        if ($issues !== []) {
            Log::warning('Production security baseline check failed.', [
                'issues' => $issues,
            ]);
        }
    }

    /**
     * Stable aliases for tenant models stored in polymorphic columns (audit_logs.auditable_type).
     *
     * Without this, the stored type would be the PHP class name, and every module move would
     * rewrite historical data. Add an alias for every new polymorphic model; never rename one
     * that is already stored (ADR-0001: module moves must not change stored data).
     * Platform models live in the central database and are not listed here.
     */
    private function registerMorphMap(): void
    {
        Relation::morphMap([
            'audit_log' => \App\Domain\Core\Audit\Models\AuditLog::class,
            'cashier_shift' => \App\Domain\Core\Cashier\Models\CashierShift::class,
            'category' => \App\Domain\Core\Catalog\Models\Category::class,
            'pricing_rule' => \App\Domain\Core\Catalog\Models\PricingRule::class,
            'pricing_rule_bundle_item' => \App\Domain\Core\Catalog\Models\PricingRuleBundleItem::class,
            'pricing_rule_buy_get_item' => \App\Domain\Core\Catalog\Models\PricingRuleBuyGetItem::class,
            'pricing_rule_qty_break' => \App\Domain\Core\Catalog\Models\PricingRuleQtyBreak::class,
            'product' => \App\Domain\Core\Catalog\Models\Product::class,
            'product_notification_read' => \App\Domain\Core\Catalog\Models\ProductNotificationRead::class,
            'customer' => \App\Domain\Core\Customer\Models\Customer::class,
            'customer_campaign' => \App\Domain\Core\Customer\Models\CustomerCampaign::class,
            'customer_campaign_log' => \App\Domain\Core\Customer\Models\CustomerCampaignLog::class,
            'customer_credit' => \App\Domain\Core\Customer\Models\CustomerCredit::class,
            'customer_segment' => \App\Domain\Core\Customer\Models\CustomerSegment::class,
            'customer_segment_membership' => \App\Domain\Core\Customer\Models\CustomerSegmentMembership::class,
            'customer_voucher' => \App\Domain\Core\Customer\Models\CustomerVoucher::class,
            'loyalty_point_history' => \App\Domain\Core\Customer\Models\LoyaltyPointHistory::class,
            'receivable' => \App\Domain\Core\Customer\Models\Receivable::class,
            'receivable_payment' => \App\Domain\Core\Customer\Models\ReceivablePayment::class,
            'goods_receiving' => \App\Domain\Core\Inventory\Models\GoodsReceiving::class,
            'goods_receiving_item' => \App\Domain\Core\Inventory\Models\GoodsReceivingItem::class,
            'stock_mutation' => \App\Domain\Core\Inventory\Models\StockMutation::class,
            'stock_opname' => \App\Domain\Core\Inventory\Models\StockOpname::class,
            'stock_opname_item' => \App\Domain\Core\Inventory\Models\StockOpnameItem::class,
            'bank_account' => \App\Domain\Core\Payment\Models\BankAccount::class,
            'payment_setting' => \App\Domain\Core\Payment\Models\PaymentSetting::class,
            'payable' => \App\Domain\Core\Purchasing\Models\Payable::class,
            'payable_payment' => \App\Domain\Core\Purchasing\Models\PayablePayment::class,
            'purchase_order' => \App\Domain\Core\Purchasing\Models\PurchaseOrder::class,
            'purchase_order_item' => \App\Domain\Core\Purchasing\Models\PurchaseOrderItem::class,
            'supplier' => \App\Domain\Core\Purchasing\Models\Supplier::class,
            'supplier_return' => \App\Domain\Core\Purchasing\Models\SupplierReturn::class,
            'supplier_return_item' => \App\Domain\Core\Purchasing\Models\SupplierReturnItem::class,
            'cart' => \App\Domain\Core\Sales\Models\Cart::class,
            'profit' => \App\Domain\Core\Sales\Models\Profit::class,
            'sales_return' => \App\Domain\Core\Sales\Models\SalesReturn::class,
            'sales_return_item' => \App\Domain\Core\Sales\Models\SalesReturnItem::class,
            'transaction' => \App\Domain\Core\Sales\Models\Transaction::class,
            'transaction_detail' => \App\Domain\Core\Sales\Models\TransactionDetail::class,
            'setting' => \App\Domain\Core\Settings\Models\Setting::class,
            'table' => \App\Domain\Fnb\Models\Table::class,
            'table_session' => \App\Domain\Fnb\Models\TableSession::class,
        ]);
    }
}
