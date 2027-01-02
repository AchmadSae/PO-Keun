<?php

namespace App\Domain\Core\Sales\Http\Controllers\Api\V1;

use App\Domain\Core\Sales\Http\Requests\ReportRequest;
use App\Domain\Core\Sales\Http\Resources\ReportTransactionResource;
use App\Domain\Core\Sales\Services\ReportScope;
use App\Domain\Core\Sales\Services\SalesInsightsService;
use App\Domain\Core\Sales\Services\SalesReportService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class ReportController extends Controller
{
    public function __construct(private readonly SalesReportService $reports) {}

    /** Pilihan filter laporan */
    public function options(Request $request, ReportScope $scope): JsonResponse
    {
        return response()->json(['data' => [
            /** @var list<array{id: int, name: string}> */
            'cashiers' => $this->reports->cashiers()->map->only(['id', 'name']),
            /** @var list<array{id: int, name: string}> */
            'categories' => $this->reports->categories()->map->only(['id', 'name']),
            'can_see_all_outlets' => $scope->options($request)['can_see_all_outlets'],
            /** @var list<string> */
            'business_profiles' => $scope->options($request)['profiles'],
        ]]);
    }

    /** Ringkasan laporan penjualan */
    public function sales(ReportRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->salesSummary($request->filters())]);
    }

    /** Transaksi di laporan penjualan */
    public function salesTransactions(ReportRequest $request): AnonymousResourceCollection
    {
        return $this->transactions($request);
    }

    /** Ringkasan laporan laba */
    public function profits(ReportRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->profitSummary($request->filters())]);
    }

    /** Transaksi di laporan laba */
    public function profitTransactions(ReportRequest $request): AnonymousResourceCollection
    {
        return $this->transactions($request);
    }

    /**
     * Wawasan penjualan: jam ramai, produk, margin, kasir, stok, promo, loyalti, dan CRM
     *
     * @response array{data: array{
     *     summary: array{orders_count: int, revenue_total: int, manual_discount_total: int, items_sold: int, profit_total: int, average_order: int},
     *     sales_by_hour: list<array{hour: int, label: string, orders_count: int, revenue_total: int}>,
     *     sales_by_day: list<array{date: string, label: string, orders_count: int, revenue_total: int}>,
     *     top_selling_products: list<array{product_id: int, product_title: string, product_sku: string|null, category_name: string|null, current_stock: int, qty_sold: int, revenue_total: int, profit_total: int, last_sold_at: string|null}>,
     *     low_performing_products: list<array{product_id: int, product_title: string, product_sku: string|null, category_name: string|null, current_stock: int, qty_sold: int, revenue_total: int, profit_total: int, last_sold_at: string|null}>,
     *     margin_by_product: list<array{product_id: int, product_title: string, category_name: string|null, qty_sold: int, revenue_total: int, profit_total: int, margin_percentage: float}>,
     *     margin_by_category: list<array{category_id: int|null, category_name: string, qty_sold: int, revenue_total: int, profit_total: int, margin_percentage: float}>,
     *     cashier_performance: list<array{cashier_id: int, cashier_name: string|null, orders_count: int, items_sold: int, revenue_total: int, profit_total: int, average_basket: int}>,
     *     repeat_customer_metrics: array{
     *         summary: array{active_customers: int, repeat_customers: int, new_customers: int, repeat_rate: float, repeat_revenue_total: int, member_revenue_total: int, non_member_revenue_total: int, member_revenue_share: float},
     *         top_customers: list<array{customer_id: int, customer_name: string|null, is_loyalty_member: bool, loyalty_tier: string|null, orders_count: int, revenue_total: int, average_basket: int, last_purchase_at: string|null}>,
     *     },
     *     stock_coverage: array{
     *         summary: array{window_days: int, critical: int, low: int, healthy: int, no_movement: int},
     *         products: list<array{product_id: int, product_title: string, product_sku: string|null, category_name: string|null, current_stock: int, qty_sold: int, revenue_total: int, average_daily_qty: float, coverage_days: float|null, coverage_status: 'critical'|'low'|'healthy'|'no_movement', last_sold_at: string|null}>,
     *     },
     *     promo_monitor: array{
     *         summary: array{active: int, scheduled: int, expired: int, inactive: int, by_kind: array{standard_discount: int, qty_break: int, bundle_price: int, buy_x_get_y: int}},
     *         active_rules: list<array{id: int, name: string, kind: string, status_label: string, priority: int, target_type: string, customer_scope: string, product_title: string|null, category_name: string|null, starts_at: string|null, ends_at: string|null}>,
     *         scheduled_rules: list<array{id: int, name: string, kind: string, status_label: string, priority: int, target_type: string, customer_scope: string, product_title: string|null, category_name: string|null, starts_at: string|null, ends_at: string|null}>,
     *         recent_audits: list<array{id: int, event: string, description: string|null, created_at: string|null}>,
     *     },
     *     loyalty_performance: array{
     *         summary: array{
     *             total_members: int, points_balance_total: int, points_earned: int, points_redeemed: int, voucher_discount_total: int,
     *             tier_distribution: array{regular: int, silver: int, gold: int, platinum: int},
     *             voucher_summary: array{active: int, scheduled: int, expired: int, used: int, inactive: int},
     *         },
     *         top_members: list<array{id: int, name: string, loyalty_tier: string|null, loyalty_points: int, loyalty_total_spent: int, loyalty_transaction_count: int}>,
     *     },
     *     crm_operations: array{
     *         summary: array{
     *             segments_total: int, segments_manual: int, segments_auto: int, segments_active: int, memberships_total: int,
     *             campaigns_total: int, campaigns_draft: int, campaigns_ready: int, campaigns_processed: int, campaigns_cancelled: int,
     *             queue_pending: int, queue_ready_to_send: int, queue_sent: int, queue_skipped: int,
     *         },
     *         recent_campaigns: list<array{id: int, name: string, type: string, status: string, channel: string, logs_count: int, processed_at: string|null, created_at: string|null}>,
     *     },
     * }}
     */
    public function insights(ReportRequest $request, SalesInsightsService $insights): JsonResponse
    {
        return response()->json(['data' => collect($insights->report($request->filters()))->mapWithKeys(fn ($value, $key) => [Str::snake($key) => $value])]);
    }

    private function transactions(ReportRequest $request): AnonymousResourceCollection
    {
        return Pagination::collection($this->reports->transactions($request->filters()), $request, ReportTransactionResource::class);
    }
}
