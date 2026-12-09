<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * audit_logs.auditable_type stored PHP class names (App\Models\*). Modular monolith moves (ADR-0001)
 * relocate those classes, so the stored type is switched to the stable morph alias registered in
 * AppServiceProvider::registerMorphMap(). Rows whose type is not listed (User, etc.) are untouched.
 *
 * The map below is a frozen copy of the aliases at the time of this migration; do not edit it later.
 */
return new class extends Migration
{
    /** @var array<string, string> old class name => morph alias */
    private const ALIASES = [
        'App\\Models\\AuditLog' => 'audit_log',
        'App\\Models\\CashierShift' => 'cashier_shift',
        'App\\Models\\Category' => 'category',
        'App\\Models\\PricingRule' => 'pricing_rule',
        'App\\Models\\PricingRuleBundleItem' => 'pricing_rule_bundle_item',
        'App\\Models\\PricingRuleBuyGetItem' => 'pricing_rule_buy_get_item',
        'App\\Models\\PricingRuleQtyBreak' => 'pricing_rule_qty_break',
        'App\\Models\\Product' => 'product',
        'App\\Models\\ProductNotificationRead' => 'product_notification_read',
        'App\\Models\\Customer' => 'customer',
        'App\\Models\\CustomerCampaign' => 'customer_campaign',
        'App\\Models\\CustomerCampaignLog' => 'customer_campaign_log',
        'App\\Models\\CustomerCredit' => 'customer_credit',
        'App\\Models\\CustomerSegment' => 'customer_segment',
        'App\\Models\\CustomerSegmentMembership' => 'customer_segment_membership',
        'App\\Models\\CustomerVoucher' => 'customer_voucher',
        'App\\Models\\LoyaltyPointHistory' => 'loyalty_point_history',
        'App\\Models\\Receivable' => 'receivable',
        'App\\Models\\ReceivablePayment' => 'receivable_payment',
        'App\\Models\\GoodsReceiving' => 'goods_receiving',
        'App\\Models\\GoodsReceivingItem' => 'goods_receiving_item',
        'App\\Models\\StockMutation' => 'stock_mutation',
        'App\\Models\\StockOpname' => 'stock_opname',
        'App\\Models\\StockOpnameItem' => 'stock_opname_item',
        'App\\Models\\BankAccount' => 'bank_account',
        'App\\Models\\PaymentSetting' => 'payment_setting',
        'App\\Models\\Payable' => 'payable',
        'App\\Models\\PayablePayment' => 'payable_payment',
        'App\\Models\\PurchaseOrder' => 'purchase_order',
        'App\\Models\\PurchaseOrderItem' => 'purchase_order_item',
        'App\\Models\\Supplier' => 'supplier',
        'App\\Models\\SupplierReturn' => 'supplier_return',
        'App\\Models\\SupplierReturnItem' => 'supplier_return_item',
        'App\\Models\\Cart' => 'cart',
        'App\\Models\\Profit' => 'profit',
        'App\\Models\\SalesReturn' => 'sales_return',
        'App\\Models\\SalesReturnItem' => 'sales_return_item',
        'App\\Models\\Transaction' => 'transaction',
        'App\\Models\\TransactionDetail' => 'transaction_detail',
        'App\\Models\\Setting' => 'setting',
        'App\\Models\\Table' => 'table',
        'App\\Models\\TableSession' => 'table_session',
    ];

    public function up(): void
    {
        foreach (self::ALIASES as $className => $alias) {
            DB::table('audit_logs')->where('auditable_type', $className)->update(['auditable_type' => $alias]);
        }
    }

    public function down(): void
    {
        foreach (self::ALIASES as $className => $alias) {
            DB::table('audit_logs')->where('auditable_type', $alias)->update(['auditable_type' => $className]);
        }
    }
};
