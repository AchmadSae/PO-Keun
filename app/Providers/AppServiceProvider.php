<?php

namespace App\Providers;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\PricingRuleBundleItem;
use App\Domain\Core\Catalog\Models\PricingRuleBuyGetItem;
use App\Domain\Core\Catalog\Models\PricingRuleQtyBreak;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductNotificationRead;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerCampaign;
use App\Domain\Core\Customer\Models\CustomerCampaignLog;
use App\Domain\Core\Customer\Models\CustomerCredit;
use App\Domain\Core\Customer\Models\CustomerSegment;
use App\Domain\Core\Customer\Models\CustomerSegmentMembership;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use App\Domain\Core\Customer\Models\LoyaltyPointHistory;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Customer\Models\ReceivablePayment;
use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Domain\Core\Inventory\Models\GoodsReceivingItem;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Inventory\Models\StockOpname;
use App\Domain\Core\Inventory\Models\StockOpnameItem;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Payment\Models\BankAccount;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\PayablePayment;
use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use App\Domain\Core\Purchasing\Models\PurchaseOrderItem;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Domain\Core\Purchasing\Models\SupplierReturn;
use App\Domain\Core\Purchasing\Models\SupplierReturnItem;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\Profit;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\SalesReturnItem;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Models\TransactionDetail;
use App\Domain\Core\Settings\Models\Setting;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\FnbReservation;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Models\TableSession;
use App\Domain\Fnb\Services\CashierLineExtras;
use App\Domain\Fnb\Services\CashierOrderContext;
use App\Domain\Retail\Catalog\Models\ProductAttribute;
use App\Domain\Retail\Catalog\Models\ProductUnit;
use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Domain\Retail\Catalog\Services\ProductUnitLookup;
use App\Domain\Retail\Catalog\Services\ProductVariantLookup;
use App\Domain\Shared\Catalog\UnitLookup;
use App\Domain\Shared\Catalog\VariantLookup;
use App\Domain\Shared\Sales\LineExtras;
use App\Domain\Shared\Sales\OrderContext;
use App\Support\ProductionSecurityBaseline;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // P5-01: Core resolves this contract without importing Retail (Shared\Outlet\CurrentOutlet pattern).
        $this->app->singleton(VariantLookup::class, ProductVariantLookup::class);

        // P5-02: same pattern, for Retail's optional alternate selling units.
        $this->app->singleton(UnitLookup::class, ProductUnitLookup::class);

        // P7-07.2: same pattern, for what F&B adds to a cashier's order.
        $this->app->bind(LineExtras::class, CashierLineExtras::class);
        $this->app->bind(OrderContext::class, CashierOrderContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerMorphMap();
        $this->constrainIdRouteParameters();
        $this->registerRateLimiters();

        $issues = ProductionSecurityBaseline::issues();

        if ($issues !== []) {
            Log::warning('Production security baseline check failed.', [
                'issues' => $issues,
            ]);
        }
    }

    /**
     * Rate limits of the public tenant endpoints (P6-14). Every group has its own counter and the
     * key holds the tenant, so polling a queue display never uses up forgot-password, and one
     * tenant never locks out another. Limits come from config/security.php ("attempts,minutes").
     */
    private function registerRateLimiters(): void
    {
        $limit = function (string $setting, Request $request, bool $perUser = false): Limit {
            [$attempts, $minutes] = array_map('intval', explode(',', (string) config($setting))) + [1 => 1];
            $who = $perUser && $request->user() ? 'user:'.$request->user()->getAuthIdentifier() : 'ip:'.$request->ip();

            return Limit::perMinutes(max(1, $minutes), max(1, $attempts))->by((tenant('id') ?? 'central').'|'.$who);
        };

        RateLimiter::for('register', fn (Request $request) => $limit('security.auth.register_throttle', $request));
        RateLimiter::for('forgot-password', fn (Request $request) => $limit('security.auth.forgot_password_throttle', $request));
        RateLimiter::for('email-verification', fn (Request $request) => $limit('security.auth.email_verification_throttle', $request, perUser: true));
        RateLimiter::for('qr-order', fn (Request $request) => $limit('security.fnb.qr_rate_limit', $request));
        RateLimiter::for('queue-display', fn (Request $request) => $limit('security.fnb.qr_rate_limit', $request));
    }

    /**
     * Route parameters that are database ids only match digits, so "/receivables/abc" is a 404
     * and never reaches PostgreSQL (22P02/22003, a 500). Add new id parameters here;
     * ServerErrorCasesTest fails when one is missing.
     */
    private function constrainIdRouteParameters(): void
    {
        $id = '[0-9]{1,18}';

        Route::patterns(array_fill_keys([
            'auditLog', 'bankAccount', 'cartItem', 'cart_id', 'cashierShift', 'category', 'crmCampaign', 'crm_campaign',
            'customer', 'customerSegment', 'customer_segment', 'customer_voucher', 'fnbOrderQueue',
            'fnbReservation', 'goodsReceiving', 'item', 'log', 'member', 'modifierGroup', 'modifier_group', 'outlet', 'payable',
            'pricing_rule', 'product', 'productAttribute', 'productUnit', 'productVariant', 'purchaseOrder',
            'receivable', 'role', 'salesReturn', 'stockOpname', 'stockTransfer', 'supplier', 'supplierReturn',
            'table', 'transaction',
        ], $id));

        // users.destroy also takes a comma separated list (bulk delete).
        Route::pattern('user', "{$id}(,{$id})*");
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
            'audit_log' => AuditLog::class,
            'cashier_shift' => CashierShift::class,
            'outlet' => Outlet::class,
            'category' => Category::class,
            'pricing_rule' => PricingRule::class,
            'pricing_rule_bundle_item' => PricingRuleBundleItem::class,
            'pricing_rule_buy_get_item' => PricingRuleBuyGetItem::class,
            'pricing_rule_qty_break' => PricingRuleQtyBreak::class,
            'product' => Product::class,
            'product_notification_read' => ProductNotificationRead::class,
            'customer' => Customer::class,
            'customer_campaign' => CustomerCampaign::class,
            'customer_campaign_log' => CustomerCampaignLog::class,
            'customer_credit' => CustomerCredit::class,
            'customer_segment' => CustomerSegment::class,
            'customer_segment_membership' => CustomerSegmentMembership::class,
            'customer_voucher' => CustomerVoucher::class,
            'loyalty_point_history' => LoyaltyPointHistory::class,
            'receivable' => Receivable::class,
            'receivable_payment' => ReceivablePayment::class,
            'goods_receiving' => GoodsReceiving::class,
            'goods_receiving_item' => GoodsReceivingItem::class,
            'stock_mutation' => StockMutation::class,
            'stock_opname' => StockOpname::class,
            'stock_opname_item' => StockOpnameItem::class,
            'bank_account' => BankAccount::class,
            'payment_setting' => PaymentSetting::class,
            'payable' => Payable::class,
            'payable_payment' => PayablePayment::class,
            'purchase_order' => PurchaseOrder::class,
            'purchase_order_item' => PurchaseOrderItem::class,
            'supplier' => Supplier::class,
            'supplier_return' => SupplierReturn::class,
            'supplier_return_item' => SupplierReturnItem::class,
            'cart' => Cart::class,
            'profit' => Profit::class,
            'sales_return' => SalesReturn::class,
            'sales_return_item' => SalesReturnItem::class,
            'transaction' => Transaction::class,
            'transaction_detail' => TransactionDetail::class,
            'setting' => Setting::class,
            'table' => Table::class,
            'table_session' => TableSession::class,
            'modifier_group' => ModifierGroup::class,
            'fnb_order_queue' => FnbOrderQueue::class,
            'fnb_reservation' => FnbReservation::class,
            'retail_product_attribute' => ProductAttribute::class,
            'retail_product_variant' => ProductVariant::class,
            'retail_product_unit' => ProductUnit::class,
        ]);
    }
}
