<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Core\Sales\Services\ReportScope;
use App\Http\Controllers\Controller;
use App\Support\DashboardSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    /**
     * Ringkasan dashboard: penjualan, laba, target, produk, stok, pelanggan, dan shift aktif
     *
     * @response array{data: array{
     *     total_categories: int, total_products: int, total_transactions: int, total_customers: int,
     *     revenue_trend: list<array{date: string, label: string, total: int}>,
     *     total_revenue: int, total_profit: int, average_order: int, today_transactions: int, today_sales: int, today_profit: int,
     *     monthly_target: int, current_month_sales: int,
     *     top_products: list<array{name: string, sku: string, qty: int, total: int}>,
     *     low_stock_products: list<array{name: string, stock: int, image: string|null}>,
     *     slow_moving_products: list<array{name: string, stock: int, image: string|null}>,
     *     recent_transactions: list<array{invoice: string, date: string, customer: string, cashier: string, total: int}>,
     *     top_customers: list<array{name: string, orders: int, total: int}>,
     *     top_locations: list<array{name: string, orders: int}>,
     *     active_shifts: list<array{id: int, opened_at: string|null, opening_cash: int, expected_cash: int, transactions_count: int, cash_sales_total: int, user: array{id: int|null, name: string|null}}>,
     * }}
     */
    public function __invoke(Request $request, DashboardSummary $summary, ReportScope $scope): JsonResponse
    {
        $request->validate([
            'outlet' => ['nullable', 'in:all'],
            'business_profile' => ['nullable', 'string', 'max:50'],
        ]);

        return response()->json(['data' => collect($summary->figures($scope->filters($request)))->mapWithKeys(fn ($value, $key) => [Str::snake($key) => $value])]);
    }
}
