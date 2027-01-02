<?php

namespace App\Support;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Cashier\Services\CashierShiftService;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Sales\Models\Profit;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Models\TransactionDetail;
use App\Domain\Core\Sales\Services\ReportScope;
use App\Domain\Core\Settings\Models\Setting;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The figures of the dashboard home page, for the page itself and for /api/v1 (P7-06.7). */
class DashboardSummary
{
    public function __construct(
        private readonly CashierShiftService $cashierShifts,
        private readonly ReportScope $reportScope
    ) {}

    /** @param array<string, mixed> $filters from ReportScope::filters() */
    public function figures(array $filters): array
    {
        // P3-08: sales figures count completed sales of the current outlet (ReportScope).
        $sales = fn () => $this->reportScope->transactions(Transaction::query(), $filters);
        $profits = fn () => Profit::withoutOutletScope()->whereIn('transaction_id', $sales()->select('transactions.id'));

        $totalCategories = Category::count();
        $totalProducts = Product::count();
        $totalTransactions = $sales()->count();
        $totalCustomers = Customer::count();
        $totalRevenue = $sales()->sum('grand_total');
        $totalProfit = $profits()->sum('total');
        $averageOrder = $sales()->avg('grand_total') ?? 0;
        $todayTransactions = $sales()->whereDate('created_at', Carbon::today())->count();

        $todaySales = $sales()->whereDate('created_at', Carbon::today())->sum('grand_total');
        $todayProfit = $profits()->whereDate('created_at', Carbon::today())->sum('total');

        // New: Monthly Target (from settings)
        $monthlyTarget = Setting::where('key', 'monthly_sales_target')->first()?->value ?? 0;
        $currentMonthSales = $sales()->whereMonth('created_at', Carbon::now()->month)
            ->whereYear('created_at', Carbon::now()->year)
            ->sum('grand_total');

        $revenueTrend = $sales()->selectRaw('DATE(created_at) as date, SUM(grand_total) as total')
            ->groupBy('date')
            ->orderBy('date', 'desc')
            ->take(12)
            ->get()
            ->map(function ($row) {
                return [
                    'date' => $row->date,
                    'label' => Carbon::parse($row->date)->format('d M'),
                    'total' => (int) $row->total,
                ];
            })
            ->reverse()
            ->values();

        $topProducts = TransactionDetail::select('product_id', DB::raw('SUM(qty) as qty'), DB::raw('SUM(price) as total'))
            ->whereIn('transaction_id', $sales()->select('transactions.id'))
            ->with('product:id,title,sku')
            ->groupBy('product_id')
            ->orderByDesc('qty')
            ->take(3)
            ->get()
            ->map(function ($detail) {
                return [
                    'name' => $detail->product?->title ?? 'Produk terhapus',
                    'sku' => $detail->product?->sku ?? '-',
                    'qty' => (int) $detail->qty,
                    'total' => (int) $detail->total,
                ];
            });

        // Low stock at the current outlet (ADR-0004), tenant total when no outlet is set.
        $outletId = app(CurrentOutlet::class)->id();
        $stockOf = fn ($product) => (int) ($outletId === null ? $product->stock : $product->outlet_stock);

        $lowStockProducts = Product::query()
            ->whereStockAt($outletId, '<', 10)
            ->withOutletFigures($outletId)
            ->orderBy($outletId === null ? 'stock' : 'outlet_stock', 'asc')
            ->take(5)
            ->get()
            ->map(function ($product) use ($stockOf) {
                return [
                    'name' => $product->title,
                    'stock' => $stockOf($product),
                    'image' => $product->image,
                ];
            });

        // New: Slow Moving Products (no sales in 30 days)
        $thirtyDaysAgo = Carbon::now()->subDays(30);
        $recentlySoldProductIds = TransactionDetail::where('created_at', '>=', $thirtyDaysAgo)
            ->whereIn('transaction_id', $sales()->select('transactions.id'))
            ->distinct()
            ->pluck('product_id');

        $slowMovingProducts = Product::whereNotIn('id', $recentlySoldProductIds)
            ->whereStockAt($outletId, '>', 0)
            ->withOutletFigures($outletId)
            ->take(5)
            ->get()
            ->map(function ($product) use ($stockOf) {
                return [
                    'name' => $product->title,
                    'stock' => $stockOf($product),
                    'image' => $product->image,
                ];
            });

        $recentTransactions = Transaction::with('cashier:id,name', 'customer:id,name')
            ->latest()
            ->take(5)
            ->get()
            ->map(function ($transaction) {
                return [
                    'invoice' => $transaction->invoice,
                    'date' => Carbon::parse($transaction->created_at)->format('d M Y'),
                    'customer' => $transaction->customer?->name ?? '-',
                    'cashier' => $transaction->cashier?->name ?? '-',
                    'total' => (int) $transaction->grand_total,
                ];
            });

        $topCustomers = $sales()->select('customer_id', DB::raw('COUNT(*) as orders'), DB::raw('SUM(grand_total) as total'))
            ->with('customer:id,name')
            ->whereNotNull('customer_id')
            ->groupBy('customer_id')
            ->orderByDesc('total')
            ->take(5)
            ->get()
            ->map(function ($row) {
                return [
                    'name' => $row->customer?->name ?? 'Pelanggan',
                    'orders' => (int) $row->orders,
                    'total' => (int) $row->total,
                ];
            });

        $topLocations = $sales()->join('customers', 'transactions.customer_id', '=', 'customers.id')
            ->select('customers.village_name', DB::raw('COUNT(*) as orders'))
            ->whereNotNull('customers.village_name')
            ->groupBy('customers.village_name')
            ->orderByDesc('orders')
            ->take(5)
            ->get()
            ->map(function ($row) {
                return [
                    'name' => $row->village_name ?? 'Lainnya',
                    'orders' => (int) $row->orders,
                ];
            });

        $activeShifts = CashierShift::query()
            ->with('user:id,name')
            ->open()
            ->latest('opened_at')
            ->take(5)
            ->get()
            ->map(function (CashierShift $shift) {
                $summary = $this->cashierShifts->calculateSummary($shift);

                return [
                    'id' => $shift->id,
                    'opened_at' => optional($shift->opened_at)?->toISOString(),
                    'opening_cash' => (int) $shift->opening_cash,
                    'expected_cash' => $summary['expected_cash'],
                    'transactions_count' => $summary['transactions_count'],
                    'cash_sales_total' => $summary['cash_sales_total'],
                    'user' => [
                        'id' => $shift->user?->id,
                        'name' => $shift->user?->name,
                    ],
                ];
            })
            ->values();

        return [
            'totalCategories' => $totalCategories,
            'totalProducts' => $totalProducts,
            'totalTransactions' => $totalTransactions,
            'totalCustomers' => $totalCustomers,
            'revenueTrend' => $revenueTrend,
            'totalRevenue' => (int) $totalRevenue,
            'totalProfit' => (int) $totalProfit,
            'averageOrder' => (int) round($averageOrder),
            'todayTransactions' => (int) $todayTransactions,
            'todaySales' => (int) $todaySales,
            'todayProfit' => (int) $todayProfit,
            'monthlyTarget' => (int) $monthlyTarget,
            'currentMonthSales' => (int) $currentMonthSales,
            'topProducts' => $topProducts,
            'lowStockProducts' => $lowStockProducts,
            'slowMovingProducts' => $slowMovingProducts,
            'recentTransactions' => $recentTransactions,
            'topCustomers' => $topCustomers,
            'topLocations' => $topLocations,
            'activeShifts' => $activeShifts,
        ];
    }
}
