<?php

namespace App\Domain\Core\Customer\Services;

use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\Receivable;
use Illuminate\Support\Collection;

class ReceivableService
{
    public function getAgingSummary(): Collection
    {
        $receivables = Receivable::where('status', '!=', 'paid')
            ->whereNotNull('due_date')
            ->get();

        $buckets = ['current', '0-30', '31-60', '61-90', '90+'];

        return collect($buckets)->map(function ($bucket) use ($receivables) {
            $filtered = $receivables->filter(fn ($r) => $r->aging_bucket === $bucket);

            return [
                'bucket' => $bucket,
                'count' => $filtered->count(),
                'total' => $filtered->sum('total'),
                'paid' => $filtered->sum('paid'),
                'remaining' => $filtered->sum(fn ($r) => max(0, $r->total - $r->paid)),
            ];
        });
    }

    public function getCustomerStatement(int $customerId): array
    {
        $customer = Customer::findOrFail($customerId);

        $receivables = Receivable::where('customer_id', $customerId)
            ->withSum('payments as total_paid', 'amount')
            ->orderBy('due_date')
            ->get();

        $receivables->transform(function ($item) {
            $item->aging_bucket = $item->aging_bucket;

            return $item;
        });

        $totalOutstanding = $receivables
            ->where('status', '!=', 'paid')
            ->sum(fn ($r) => max(0, $r->total - $r->total_paid));

        $totalPaid = $receivables->sum('total_paid');

        return [
            'customer' => $customer,
            'receivables' => $receivables,
            'total_outstanding' => $totalOutstanding,
            'total_paid' => $totalPaid,
        ];
    }

    public function getCollectionRate(): array
    {
        $totalReceivables = Receivable::sum('total');
        $totalPaid = Receivable::sum('paid');

        $paidReceivables = Receivable::where('status', 'paid')->count();
        $totalReceivablesCount = Receivable::count();

        return [
            'total_receivables_amount' => $totalReceivables,
            'total_paid_amount' => $totalPaid,
            'collection_rate' => $totalReceivables > 0
                ? round(($totalPaid / $totalReceivables) * 100, 2)
                : 0,
            'paid_count' => $paidReceivables,
            'total_count' => $totalReceivablesCount,
        ];
    }

    /**
     * Customers with the largest outstanding balance. Total and paid both come from the
     * customer's unpaid receivables only, so a settled receivable does not hide an open one.
     * Ordered by a subquery: PostgreSQL does not allow a select alias inside an ORDER BY
     * expression.
     */
    public function getTopCustomersByReceivable(int $limit = 10): Collection
    {
        $unpaid = fn ($q) => $q->where('status', '!=', 'paid');

        return Customer::query()
            ->whereHas('receivables', $unpaid)
            ->withSum(['receivables as total_receivable' => $unpaid], 'total')
            ->withSum(['receivables as total_paid' => $unpaid], 'paid')
            ->orderByDesc(
                Receivable::query()
                    ->selectRaw('COALESCE(SUM(total - paid), 0)')
                    ->whereColumn('receivables.customer_id', 'customers.id')
                    ->where('status', '!=', 'paid')
            )
            ->orderBy('customers.id')
            ->limit($limit)
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'total_receivable' => $c->total_receivable ?? 0,
                'total_paid' => $c->total_paid ?? 0,
                'remaining' => max(0, ($c->total_receivable ?? 0) - ($c->total_paid ?? 0)),
            ])
            ->filter(fn ($c) => $c['remaining'] > 0)
            ->values();
    }
}
