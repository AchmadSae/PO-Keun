<?php

namespace App\Domain\Core\Purchasing\Services;

use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\Supplier;
use Illuminate\Support\Collection;

class PayableAgingService
{
    /**
     * @scramble-return list<array{bucket: string, count: int, total: int, paid: int, remaining: int}>
     */
    public function getAgingSummary(): Collection
    {
        $payables = Payable::where('status', '!=', 'paid')
            ->whereNotNull('due_date')
            ->get();

        $buckets = ['current', '0-30', '31-60', '61-90', '90+'];

        return collect($buckets)->map(function ($bucket) use ($payables) {
            $filtered = $payables->filter(fn ($p) => $p->aging_bucket === $bucket);

            return [
                'bucket' => $bucket,
                'count' => $filtered->count(),
                'total' => $filtered->sum('total'),
                'paid' => $filtered->sum('paid'),
                'remaining' => $filtered->sum(fn ($p) => max(0, $p->total - $p->paid)),
            ];
        });
    }

    /**
     * Suppliers with the largest outstanding balance; same rules as
     * ReceivableService::getTopCustomersByReceivable().
     */
    public function getTopSuppliersByPayable(int $limit = 10): Collection
    {
        $unpaid = fn ($q) => $q->where('status', '!=', 'paid');

        return Supplier::query()
            ->whereHas('payables', $unpaid)
            ->withSum(['payables as total_payable' => $unpaid], 'total')
            ->withSum(['payables as total_paid' => $unpaid], 'paid')
            ->orderByDesc(
                Payable::query()
                    ->selectRaw('COALESCE(SUM(total - paid), 0)')
                    ->whereColumn('payables.supplier_id', 'suppliers.id')
                    ->where('status', '!=', 'paid')
            )
            ->orderBy('suppliers.id')
            ->limit($limit)
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'total_payable' => $s->total_payable ?? 0,
                'total_paid' => $s->total_paid ?? 0,
                'remaining' => max(0, ($s->total_payable ?? 0) - ($s->total_paid ?? 0)),
            ])
            ->filter(fn ($s) => $s['remaining'] > 0)
            ->values();
    }

    public function getDueSoonPayables(int $days = 7): Collection
    {
        return Payable::where('status', '!=', 'paid')
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [now()->format('Y-m-d'), now()->addDays($days)->format('Y-m-d')])
            ->with('supplier:id,name')
            ->orderBy('due_date')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'document_number' => $p->document_number,
                'supplier_name' => $p->supplier?->name,
                'due_date' => $p->due_date?->toDateString(),
                'remaining' => max(0, $p->total - $p->paid),
                'aging_bucket' => $p->aging_bucket,
            ]);
    }
}
