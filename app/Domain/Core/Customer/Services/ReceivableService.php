<?php

namespace App\Domain\Core\Customer\Services;

use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Customer\Models\ReceivablePayment;
use App\Domain\Core\Payment\Models\BankAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceivableService
{
    /** @param array<string, mixed> $data validated by PayReceivableRequest */
    public function pay(Receivable $receivable, array $data, int $userId): ReceivablePayment
    {
        return DB::transaction(function () use ($receivable, $data, $userId) {
            // Two payments at once must not exceed the debt together.
            Receivable::query()->whereKey($receivable->id)->lockForUpdate()->firstOrFail();
            $receivable->refresh();

            if ($data['amount'] > $receivable->remaining) {
                throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa piutang.']);
            }

            $payment = ReceivablePayment::create([
                'receivable_id' => $receivable->id,
                'paid_at' => $data['paid_at'],
                'amount' => $data['amount'],
                'method' => $data['method'],
                'bank_account_id' => $data['bank_account_id'] ?? null,
                'note' => $data['note'] ?? null,
                'user_id' => $userId,
            ]);

            $receivable->paid += $data['amount'];
            $receivable->status = $receivable->statusNow();
            $receivable->save();

            $receivable->transaction?->update([
                'payment_status' => $receivable->status === 'paid' ? 'paid' : 'unpaid',
            ]);

            return $payment;
        });
    }

    /** Accounts a payment can arrive at. */
    public function bankAccounts(): Collection
    {
        return BankAccount::active()->ordered()->get(['id', 'bank_name', 'account_number', 'account_name', 'logo']);
    }

    /**
     * @scramble-return list<array{bucket: string, count: int, total: int, paid: int, remaining: int}>
     */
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
        $totalReceivables = (int) Receivable::sum('total');
        $totalPaid = (int) Receivable::sum('paid');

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
     *
     * @scramble-return list<array{id: int, name: string, total_receivable: int, total_paid: int, remaining: int}>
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
                'total_receivable' => (int) $c->total_receivable,
                'total_paid' => (int) $c->total_paid,
                'remaining' => max(0, ($c->total_receivable ?? 0) - ($c->total_paid ?? 0)),
            ])
            ->filter(fn ($c) => $c['remaining'] > 0)
            ->values();
    }
}
