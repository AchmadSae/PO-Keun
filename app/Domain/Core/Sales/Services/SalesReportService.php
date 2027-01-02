<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Sales\Models\Profit;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Models\TransactionDetail;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The sales and profit reports of the dashboard pages and /api/v1 (P7-06.7); ReportScope decides which sales count. */
class SalesReportService
{
    public function __construct(private readonly ReportScope $scope) {}

    /** The counted sales with their item count and profit, newest first. */
    public function transactions(array $filters): Builder
    {
        return $this->counted($filters)
            ->with(['cashier:id,name', 'customer:id,name', 'outlet:id,name'])
            ->withSum('details as total_items', 'qty')
            ->withSum(['profits as total_profit' => fn ($q) => $q->withoutGlobalScope('outlet')], 'total')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /** @return array{orders_count: int, revenue_total: int, discount_total: int, items_sold: int, profit_total: int, average_order: int} */
    public function salesSummary(array $filters): array
    {
        $totals = $this->totals($filters);

        return [
            ...$totals,
            'average_order' => $totals['orders_count'] > 0 ? (int) round($totals['revenue_total'] / $totals['orders_count']) : 0,
        ];
    }

    public function profitSummary(array $filters): array
    {
        $totals = $this->totals($filters);
        $best = $this->transactions($filters)->get()->sortByDesc('total_profit')->first();

        return [
            'profit_total' => $totals['profit_total'],
            'revenue_total' => $totals['revenue_total'],
            'orders_count' => $totals['orders_count'],
            'items_sold' => $totals['items_sold'],
            'average_profit' => $totals['orders_count'] > 0 ? (int) round($totals['profit_total'] / $totals['orders_count']) : 0,
            'margin' => $totals['revenue_total'] > 0 ? round(($totals['profit_total'] / $totals['revenue_total']) * 100, 2) : 0,
            'best_invoice' => $best?->invoice,
            'best_profit' => (int) ($best?->total_profit ?? 0),
        ];
    }

    public function cashiers(): Collection
    {
        return User::select('id', 'name')->orderBy('name')->get();
    }

    public function customers(): Collection
    {
        return Customer::select('id', 'name')->orderBy('name')->get();
    }

    public function categories(): Collection
    {
        return Category::select('id', 'name')->orderBy('name')->get();
    }

    private function totals(array $filters): array
    {
        $totals = $this->counted($filters)
            ->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(grand_total), 0) as revenue_total, COALESCE(SUM(discount), 0) as discount_total')
            ->first();
        $ids = $this->counted($filters)->select('transactions.id');

        return [
            'orders_count' => (int) $totals->orders_count,
            'revenue_total' => (int) $totals->revenue_total,
            'discount_total' => (int) $totals->discount_total,
            'items_sold' => (int) TransactionDetail::whereIn('transaction_id', clone $ids)->sum('qty'),
            'profit_total' => (int) Profit::withoutOutletScope()->whereIn('transaction_id', $ids)->sum('total'),
        ];
    }

    private function counted(array $filters): Builder
    {
        return $this->scope->transactions(Transaction::query(), $filters)
            ->when($filters['invoice'] ?? null, fn ($q, $invoice) => $q->where('invoice', 'ilike', "%{$invoice}%"))
            ->when($filters['cashier_id'] ?? null, fn ($q, $cashier) => $q->where('cashier_id', $cashier))
            ->when($filters['customer_id'] ?? null, fn ($q, $customer) => $q->where('customer_id', $customer))
            ->when($filters['start_date'] ?? null, fn ($q, $start) => $q->whereDate('created_at', '>=', $start))
            ->when($filters['end_date'] ?? null, fn ($q, $end) => $q->whereDate('created_at', '<=', $end));
    }
}
