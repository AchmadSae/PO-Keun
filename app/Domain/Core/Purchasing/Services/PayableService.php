<?php

namespace App\Domain\Core\Purchasing\Services;

use App\Domain\Core\Payment\Models\BankAccount;
use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\PayablePayment;
use App\Domain\Core\Purchasing\Models\Supplier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Supplier debts entered by hand, their payments and the statement of one supplier. */
class PayableService
{
    /** @param array<string, mixed> $data validated by StorePayableRequest */
    public function create(array $data): Payable
    {
        return Payable::create([
            ...$data,
            'document_number' => ($data['document_number'] ?? null) ?: 'INV-'.Str::upper(Str::random(8)),
            'status' => 'unpaid',
            'paid' => 0,
        ]);
    }

    /** @param array<string, mixed> $data validated by PayPayableRequest */
    public function pay(Payable $payable, array $data, int $userId): PayablePayment
    {
        return DB::transaction(function () use ($payable, $data, $userId) {
            // Two payments at once must not exceed the debt together.
            Payable::query()->whereKey($payable->id)->lockForUpdate()->firstOrFail();
            $payable->refresh();

            if ($data['amount'] > $payable->remaining) {
                throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa hutang.']);
            }

            $payment = PayablePayment::create([
                'payable_id' => $payable->id,
                'paid_at' => $data['paid_at'],
                'amount' => $data['amount'],
                'method' => $data['method'],
                'bank_account_id' => $data['bank_account_id'] ?? null,
                'note' => $data['note'] ?? null,
                'user_id' => $userId,
            ]);

            $payable->paid += $data['amount'];
            $payable->status = $payable->statusNow();
            $payable->save();

            return $payment;
        });
    }

    /** @return array{payables: Collection<int, Payable>, aging_summary: Collection, total_outstanding: float|int} */
    public function statement(Supplier $supplier): array
    {
        $payables = $supplier->payables()->withSum('payments as total_paid', 'amount')->orderBy('due_date')->get();

        foreach ($payables as $payable) {
            $payable->status = $payable->statusNow();
        }

        $outstanding = fn (Payable $payable) => max(0, $payable->total - $payable->total_paid);

        return [
            'payables' => $payables,
            'aging_summary' => $payables->groupBy('aging_bucket')->map(fn (Collection $group, string $bucket) => [
                'bucket' => $bucket,
                'count' => $group->count(),
                'total' => $group->sum('total'),
                'paid' => $group->sum('total_paid'),
                'remaining' => $group->sum($outstanding),
            ])->values(),
            'total_outstanding' => $payables->where('status', '!=', 'paid')->sum($outstanding),
        ];
    }

    /** Accounts a payment can be made from. */
    public function bankAccounts(): Collection
    {
        return BankAccount::active()->ordered()->get(['id', 'bank_name', 'account_number', 'account_name', 'logo']);
    }
}
