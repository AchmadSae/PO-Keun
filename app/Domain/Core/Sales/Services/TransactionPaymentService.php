<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Sales\Events\TransactionPaid;
use App\Domain\Core\Sales\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * The only way a pending transaction changes payment status (P7-07.1): payment webhooks and the
 * cashier's manual confirmation both go through here, so both commit stock the same way.
 */
class TransactionPaymentService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /** Manual confirmation by the cashier, audited. False when the transaction was already paid. */
    public function confirm(Transaction $transaction): bool
    {
        // Same path as the webhooks (P7-07.1): a QR order takes its stock out here, once.
        $beforeStatus = $this->applyStatus($transaction, 'paid');

        if ($beforeStatus === 'paid') {
            return false;
        }

        $payload = fn (string $status) => [
            'invoice' => $transaction->invoice,
            'payment_method' => $transaction->payment_method,
            'payment_status' => $status,
            'bank_account_id' => $transaction->bank_account_id,
        ];

        $this->auditLogService->log(
            event: 'transaction.payment_confirmed',
            module: 'transactions',
            auditable: $transaction,
            description: "Pembayaran untuk invoice {$transaction->invoice} dikonfirmasi.",
            before: $payload($beforeStatus),
            after: $payload('paid'),
            meta: [
                'invoice' => $transaction->invoice,
                'bank_account_id' => $transaction->bank_account_id,
            ],
        );

        return true;
    }

    /**
     * Applies $newStatus under a row lock and returns the status the transaction had before.
     *
     * - `TransactionPaid` (stock commit) fires only on the transition into `paid`, so concurrent or
     *   repeated calls fire it once.
     * - A transaction that is already `paid` is never downgraded: the call changes nothing.
     */
    public function applyStatus(Transaction $transaction, string $newStatus, ?string $reference = null): string
    {
        [$locked, $previousStatus] = DB::transaction(function () use ($transaction, $newStatus, $reference) {
            $locked = Transaction::query()->lockForUpdate()->findOrFail($transaction->id);
            $previousStatus = (string) $locked->payment_status;

            if ($previousStatus !== 'paid' || $newStatus === 'paid') {
                $locked->update([
                    'payment_status' => $newStatus,
                    'payment_reference' => $reference ?: $locked->payment_reference,
                ]);
            }

            return [$locked, $previousStatus];
        });

        // After the commit, so a rolled-back payment can never leave a stock job in the queue.
        if ($newStatus === 'paid' && $previousStatus !== 'paid') {
            event(new TransactionPaid($locked));
        }

        return $previousStatus;
    }
}
