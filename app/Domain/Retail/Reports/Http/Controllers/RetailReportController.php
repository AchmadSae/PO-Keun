<?php

namespace App\Domain\Retail\Reports\Http\Controllers;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Sales\Models\Profit;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Models\TransactionDetail;
use App\Domain\Core\Sales\Services\ReportScope;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * P5-06: per-SKU/variant sales, margin and return report for Retail, plus an outlet comparison
 * table (shown only when the report covers every outlet). Retail uses Core contracts (ADR-0001);
 * this controller never touches Retail's own `retail_*` tables except through plain joins on the
 * ids already carried by `transaction_details`/`sales_return_items` (no new Retail dependency).
 */
class RetailReportController extends Controller
{
    public function __construct(
        private readonly ReportScope $reportScope
    ) {}

    public function index(Request $request): Response
    {
        $filters = [
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
            'category_id' => $request->input('category_id'),
            'search' => $request->input('search'),
            ...$this->reportScope->filters($request),
        ];

        return Inertia::render('Dashboard/Reports/Retail', [
            'filters' => $filters,
            'categories' => Category::select('id', 'name')->orderBy('name')->get(),
            'reportScope' => $this->reportScope->options($request),
            'summary' => $this->summary($filters),
            'skuRows' => $this->skuVariantReport($filters),
            'outletComparison' => $this->outletComparison($filters),
        ]);
    }

    /**
     * One row per plain product, and one row per variant (not collapsed into its parent
     * product) — a product with variants contributes only variant rows, since once a product
     * has a variant its own price/stock are no longer sold directly (P5-01).
     */
    private function skuVariantReport(array $filters): LengthAwarePaginator
    {
        $outletId = $this->reportScope->outletId($filters);

        $subtotalSub = DB::table('transaction_details')
            ->selectRaw('transaction_id, SUM(price) as subtotal_after_promo')
            ->groupBy('transaction_id');

        $returnsSub = $this->returnsBySkuQuery($filters);

        $query = DB::table('transaction_details as td')
            ->join('transactions as t', 't.id', '=', 'td.transaction_id')
            ->join('products as p', 'p.id', '=', 'td.product_id')
            ->leftJoin('retail_product_variants as v', 'v.id', '=', 'td.product_variant_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->joinSub($subtotalSub, 'tx', fn ($join) => $join->on('tx.transaction_id', '=', 'td.transaction_id'))
            ->leftJoinSub($returnsSub, 'ret', function ($join) {
                $join->on('ret.product_id', '=', 'td.product_id')
                    ->where(fn ($q) => $q
                        ->whereColumn('ret.product_variant_id', 'td.product_variant_id')
                        ->orWhere(fn ($q2) => $q2->whereNull('ret.product_variant_id')->whereNull('td.product_variant_id')));
            });

        $this->reportScope->apply($query, $filters, 't');

        $stock = $this->stockExpression($query, $outletId);

        $query
            ->when($filters['start_date'] ?? null, fn ($q, $d) => $q->whereDate('t.created_at', '>=', $d))
            ->when($filters['end_date'] ?? null, fn ($q, $d) => $q->whereDate('t.created_at', '<=', $d))
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('p.category_id', $id))
            ->when($filters['search'] ?? null, function ($q, $search) {
                $q->where(function ($q2) use ($search) {
                    $q2->whereLike('p.title', "%{$search}%")
                        ->orWhereLike('p.sku', "%{$search}%")
                        ->orWhereLike('p.barcode', "%{$search}%")
                        ->orWhereLike('v.sku', "%{$search}%")
                        ->orWhereLike('v.barcode', "%{$search}%");
                });
            });

        $query
            ->selectRaw("
                td.product_id,
                td.product_variant_id,
                p.title as product_title,
                p.sku as product_sku,
                p.barcode as product_barcode,
                p.buy_price as product_buy_price,
                v.sku as variant_sku,
                v.barcode as variant_barcode,
                v.buy_price as variant_buy_price,
                td.variant_label,
                c.name as category_name,
                {$stock} as current_stock,
                SUM(td.qty) as qty_sold,
                SUM(td.price) as revenue_total,
                SUM((td.price - ROUND((COALESCE(t.discount, 0) * td.price) / NULLIF(tx.subtotal_after_promo, 0))) - (COALESCE(v.buy_price, p.buy_price) * td.qty)) as profit_total,
                COALESCE(MAX(ret.qty_returned), 0) as qty_returned,
                COALESCE(MAX(ret.return_value), 0) as return_value
            ")
            ->groupBy(
                'td.product_id',
                'td.product_variant_id',
                'p.title',
                'p.sku',
                'p.barcode',
                'p.buy_price',
                'v.sku',
                'v.barcode',
                'v.buy_price',
                'td.variant_label',
                'c.name'
            )
            ->orderByDesc('revenue_total');

        $paginator = $query->paginate(20)->withQueryString();

        $paginator->getCollection()->transform(fn ($row) => $this->mapSkuRow($row));

        return $paginator;
    }

    private function mapSkuRow(object $row): array
    {
        $isVariant = $row->product_variant_id !== null;
        $sku = $isVariant ? ($row->variant_sku ?: $row->product_sku) : $row->product_sku;
        $barcode = $isVariant ? ($row->variant_barcode ?: $row->product_barcode) : $row->product_barcode;
        $title = $row->product_title.($isVariant && $row->variant_label ? ' - '.$row->variant_label : '');
        $qtySold = (int) $row->qty_sold;
        $revenue = (int) round($row->revenue_total);
        $profit = (int) round($row->profit_total);
        $qtyReturned = (int) $row->qty_returned;
        $returnValue = (int) round($row->return_value);

        return [
            'product_id' => (int) $row->product_id,
            'product_variant_id' => $isVariant ? (int) $row->product_variant_id : null,
            'sku' => $sku,
            'barcode' => $barcode,
            'title' => $title,
            'category_name' => $row->category_name,
            'current_stock' => (int) $row->current_stock,
            'qty_sold' => $qtySold,
            'revenue_total' => $revenue,
            'profit_total' => $profit,
            'margin_percentage' => $revenue > 0 ? round(($profit / $revenue) * 100, 2) : 0,
            'qty_returned' => $qtyReturned,
            'return_value' => $returnValue,
            'return_rate_percentage' => $qtySold > 0 ? round(($qtyReturned / $qtySold) * 100, 2) : 0,
        ];
    }

    /** Qty returned/refunded+credited value per product/variant, from completed sales returns only. */
    private function returnsBySkuQuery(array $filters)
    {
        $outletId = $this->reportScope->outletId($filters);

        return DB::table('sales_return_items as sri')
            ->join('sales_returns as sr', 'sr.id', '=', 'sri.sales_return_id')
            ->join('transaction_details as rtd', 'rtd.id', '=', 'sri.transaction_detail_id')
            ->where('sr.status', 'completed')
            ->when($outletId !== null, fn ($q) => $q->where('sr.outlet_id', $outletId))
            ->when($filters['start_date'] ?? null, fn ($q, $d) => $q->whereDate('sr.completed_at', '>=', $d))
            ->when($filters['end_date'] ?? null, fn ($q, $d) => $q->whereDate('sr.completed_at', '<=', $d))
            ->selectRaw('sri.product_id, rtd.product_variant_id, SUM(sri.qty_return) as qty_returned, SUM(sri.subtotal) as return_value')
            ->groupBy('sri.product_id', 'rtd.product_variant_id');
    }

    /** Current stock column for the report: tenant-wide total covering every outlet, or the one outlet in scope (ADR-0004). */
    private function stockExpression($query, ?int $outletId): string
    {
        if ($outletId === null) {
            return 'COALESCE(v.stock, p.stock)';
        }

        $query->leftJoin('product_outlet_settings as pos', fn ($join) => $join
            ->on('pos.product_id', '=', 'p.id')
            ->where('pos.outlet_id', $outletId));

        $query->leftJoin('retail_product_variant_outlet_settings as vos', fn ($join) => $join
            ->on('vos.product_variant_id', '=', 'v.id')
            ->where('vos.outlet_id', $outletId));

        return 'CASE WHEN td.product_variant_id IS NOT NULL THEN COALESCE(MAX(vos.stock), 0) ELSE COALESCE(MAX(pos.stock), 0) END';
    }

    /** One row per outlet (revenue, margin, returns) — only meaningful, and only built, when the report covers every outlet. */
    private function outletComparison(array $filters): array
    {
        if ($this->reportScope->outletId($filters) !== null) {
            return [];
        }

        $txByOutlet = DB::table('transactions as t');
        $this->reportScope->apply($txByOutlet, $filters, 't');
        $txByOutlet
            ->when($filters['start_date'] ?? null, fn ($q, $d) => $q->whereDate('t.created_at', '>=', $d))
            ->when($filters['end_date'] ?? null, fn ($q, $d) => $q->whereDate('t.created_at', '<=', $d))
            ->selectRaw('t.outlet_id, COUNT(*) as orders_count, COALESCE(SUM(t.grand_total), 0) as revenue_total')
            ->groupBy('t.outlet_id');

        $profitByOutlet = DB::table('transactions as t')
            ->join('profits as pr', 'pr.transaction_id', '=', 't.id');
        $this->reportScope->apply($profitByOutlet, $filters, 't');
        $profitByOutlet
            ->when($filters['start_date'] ?? null, fn ($q, $d) => $q->whereDate('t.created_at', '>=', $d))
            ->when($filters['end_date'] ?? null, fn ($q, $d) => $q->whereDate('t.created_at', '<=', $d))
            ->selectRaw('t.outlet_id, COALESCE(SUM(pr.total), 0) as profit_total')
            ->groupBy('t.outlet_id');

        $returnsByOutlet = DB::table('sales_returns')
            ->where('status', 'completed')
            ->when($filters['start_date'] ?? null, fn ($q, $d) => $q->whereDate('completed_at', '>=', $d))
            ->when($filters['end_date'] ?? null, fn ($q, $d) => $q->whereDate('completed_at', '<=', $d))
            ->selectRaw('outlet_id, COUNT(*) as returns_count, COALESCE(SUM(COALESCE(refund_amount, 0) + COALESCE(credited_amount, 0)), 0) as return_value')
            ->groupBy('outlet_id');

        return DB::query()
            ->fromSub($txByOutlet, 'tx')
            ->leftJoinSub($profitByOutlet, 'pf', fn ($join) => $join->on('pf.outlet_id', '=', 'tx.outlet_id'))
            ->leftJoinSub($returnsByOutlet, 'ret', fn ($join) => $join->on('ret.outlet_id', '=', 'tx.outlet_id'))
            ->leftJoin('outlets as o', 'o.id', '=', 'tx.outlet_id')
            ->selectRaw('
                tx.outlet_id,
                o.name as outlet_name,
                tx.orders_count,
                tx.revenue_total,
                COALESCE(pf.profit_total, 0) as profit_total,
                COALESCE(ret.returns_count, 0) as returns_count,
                COALESCE(ret.return_value, 0) as return_value
            ')
            ->orderByDesc('tx.revenue_total')
            ->get()
            ->map(fn ($row) => [
                'outlet_id' => (int) $row->outlet_id,
                'outlet_name' => $row->outlet_name,
                'orders_count' => (int) $row->orders_count,
                'revenue_total' => (int) round($row->revenue_total),
                'profit_total' => (int) round($row->profit_total),
                'margin_percentage' => $row->revenue_total > 0 ? round(($row->profit_total / $row->revenue_total) * 100, 2) : 0,
                'returns_count' => (int) $row->returns_count,
                'return_value' => (int) round($row->return_value),
            ])
            ->all();
    }

    private function summary(array $filters): array
    {
        $outletId = $this->reportScope->outletId($filters);

        $txQuery = $this->reportScope->transactions(Transaction::query(), $filters)
            ->when($filters['start_date'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($filters['end_date'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d));

        $transactionIds = (clone $txQuery)->pluck('id');
        $revenueTotal = (clone $txQuery)->sum('grand_total');
        $itemsSold = $transactionIds->isNotEmpty()
            ? TransactionDetail::whereIn('transaction_id', $transactionIds)->sum('qty')
            : 0;
        $profitTotal = $transactionIds->isNotEmpty()
            ? Profit::withoutOutletScope()->whereIn('transaction_id', $transactionIds)->sum('total')
            : 0;

        $returnsQuery = SalesReturn::withoutOutletScope()
            ->where('status', 'completed')
            ->when($outletId !== null, fn ($q) => $q->where('outlet_id', $outletId))
            ->when($filters['start_date'] ?? null, fn ($q, $d) => $q->whereDate('completed_at', '>=', $d))
            ->when($filters['end_date'] ?? null, fn ($q, $d) => $q->whereDate('completed_at', '<=', $d));

        $returnIds = (clone $returnsQuery)->pluck('id');
        $returnsCount = $returnIds->count();
        $returnValue = (clone $returnsQuery)->sum(DB::raw('COALESCE(refund_amount, 0) + COALESCE(credited_amount, 0)'));
        $returnedQty = $returnIds->isNotEmpty()
            ? DB::table('sales_return_items')->whereIn('sales_return_id', $returnIds)->sum('qty_return')
            : 0;

        return [
            'revenue_total' => (int) round($revenueTotal),
            'profit_total' => (int) $profitTotal,
            'margin_percentage' => $revenueTotal > 0 ? round(($profitTotal / $revenueTotal) * 100, 2) : 0,
            'items_sold' => (int) $itemsSold,
            'returns_count' => (int) $returnsCount,
            'return_value' => (int) round($returnValue),
            'returned_qty' => (int) $returnedQty,
            'return_rate_percentage' => $itemsSold > 0 ? round(($returnedQty / $itemsSold) * 100, 2) : 0,
        ];
    }
}
