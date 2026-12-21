<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Cashier\Services\CashierShiftService;
use App\Domain\Core\Customer\Models\CustomerCredit;
use App\Domain\Core\Inventory\Services\StockMutationService;
use App\Domain\Core\Sales\Models\Profit;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\SalesReturnItem;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Models\TransactionDetail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sales return business rules (P3-09, ADR-0001 rule 5): draft payload and settlement,
 * creating/updating drafts, and completing a return (restock + ledger, profit reversal,
 * receivable adjustment, store credit). Audit logging and access checks stay in the controller.
 */
class SalesReturnService
{
    public function __construct(
        private readonly StockMutationService $stockMutationService,
        private readonly CashierShiftService $cashierShiftService,
    ) {}

    public function createDraft(Transaction $transaction, array $payload, ?int $cashierId): SalesReturn
    {
        return DB::transaction(function () use ($transaction, $payload, $cashierId) {
            $salesReturn = SalesReturn::create([
                // ADR-0004: a return belongs to the outlet of the original sale.
                'outlet_id' => $transaction->outlet_id,
                'code' => $this->generateCode(),
                'transaction_id' => $transaction->id,
                'customer_id' => $transaction->customer_id,
                'cashier_id' => $cashierId,
                'status' => 'draft',
                'return_type' => $payload['return_type'],
                'refund_amount' => $payload['refund_amount'],
                'credited_amount' => $payload['credited_amount'],
                'total_return_amount' => $payload['total_return_amount'],
                'notes' => $payload['notes'],
            ]);

            $salesReturn->items()->createMany($payload['items']);

            return $salesReturn;
        });
    }

    public function updateDraft(SalesReturn $salesReturn, array $payload): void
    {
        DB::transaction(function () use ($salesReturn, $payload) {
            $salesReturn->update([
                'return_type' => $payload['return_type'],
                'refund_amount' => $payload['refund_amount'],
                'credited_amount' => $payload['credited_amount'],
                'total_return_amount' => $payload['total_return_amount'],
                'notes' => $payload['notes'],
            ]);

            $salesReturn->items()->delete();
            $salesReturn->items()->createMany($payload['items']);
        });
    }

    /** Complete a draft return in one database transaction (requires the user's open cashier shift). */
    public function complete(SalesReturn $salesReturn, int $userId): void
    {
        DB::transaction(function () use ($salesReturn, $userId) {
            $activeShift = $this->cashierShiftService->requireActiveShiftForUser(
                $userId,
                lockForUpdate: true
            );

            // ADR-0004 (P3-08): the refund leaves the drawer of a shift at the outlet of the sale.
            if ((int) $activeShift->outlet_id !== (int) $salesReturn->outlet_id) {
                throw ValidationException::withMessages([
                    'sales_return' => 'Retur hanya bisa diselesaikan dari shift kasir di outlet transaksi asal.',
                ]);
            }

            $salesReturn->load([
                'transaction.receivable',
                'items.product',
                'items.transactionDetail',
            ]);

            if ($salesReturn->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'sales_return' => 'Draft retur belum memiliki item.',
                ]);
            }

            $returnedQtyMap = $this->getCompletedReturnedQtyMap(
                $salesReturn->transaction_id,
                excludeSalesReturnId: $salesReturn->id,
            );

            foreach ($salesReturn->items as $item) {
                $detail = $item->transactionDetail;

                if (! $detail || $item->qty_return < 1) {
                    throw ValidationException::withMessages([
                        'sales_return' => 'Seluruh item retur harus memiliki kuantitas minimal 1.',
                    ]);
                }

                $returnedBefore = (int) ($returnedQtyMap[$detail->id] ?? 0);
                $remainingQty = (int) $detail->qty - $returnedBefore;

                if ($item->qty_return > $remainingQty) {
                    throw ValidationException::withMessages([
                        'sales_return' => 'Ada item retur yang melebihi sisa qty yang bisa diretur.',
                    ]);
                }
            }

            foreach ($salesReturn->items as $item) {
                if ($item->restock_to_inventory && $item->product) {
                    // ADR-0004: restock goes back to the outlet of the return (= of the original sale).
                    $this->stockMutationService->recordSalesReturnRestock(
                        product: $item->product,
                        salesReturn: $salesReturn,
                        qty: (int) $item->qty_return,
                        reason: $item->return_reason,
                        userId: $userId,
                    );
                }

                $detail = $item->transactionDetail;
                $buyPrice = (int) ($item->product?->buy_price ?? 0);
                $margin = $this->returnedNetSales($detail, (int) $item->qty_return) - $buyPrice * (int) $item->qty_return;

                Profit::create([
                    'outlet_id' => $salesReturn->outlet_id,
                    'transaction_id' => $salesReturn->transaction_id,
                    'total' => -$margin,
                ]);
            }

            $salesReturn->loadMissing('transaction.receivable');
            $settlement = $this->calculateSettlement(
                $salesReturn->transaction,
                (int) $salesReturn->total_return_amount,
                $salesReturn->return_type
            );

            $salesReturn->update([
                'cashier_shift_id' => $activeShift->id,
                'return_type' => $settlement['return_type'],
                'refund_amount' => $settlement['refund_amount'],
                'credited_amount' => $settlement['credited_amount'],
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            if ($salesReturn->transaction->payment_method === 'pay_later' && $salesReturn->transaction->receivable) {
                $receivable = $salesReturn->transaction->receivable()->lockForUpdate()->first();

                if ($receivable) {
                    $receivable->update([
                        'total' => $settlement['receivable_total_after'],
                        'status' => $this->determineReceivableStatus(
                            total: $settlement['receivable_total_after'],
                            paid: (int) $receivable->paid,
                            dueDate: $receivable->due_date,
                        ),
                    ]);
                }
            }

            if (
                $salesReturn->return_type === 'store_credit'
                && $salesReturn->customer_id
                && $salesReturn->credited_amount > 0
            ) {
                CustomerCredit::create([
                    'customer_id' => $salesReturn->customer_id,
                    'sales_return_id' => $salesReturn->id,
                    'amount' => $salesReturn->credited_amount,
                    'balance' => $salesReturn->credited_amount,
                    'notes' => 'Saldo toko dari retur penjualan '.$salesReturn->code,
                ]);
            }
        });
    }

    public function prepareDraftPayload(Transaction $transaction, array $validated, ?int $excludeSalesReturnId = null): array
    {
        $details = $transaction->details->keyBy('id');
        $returnedQtyMap = $this->getCompletedReturnedQtyMap($transaction->id, $excludeSalesReturnId);

        $returnType = $validated['return_type'];

        if (! $transaction->customer_id) {
            $returnType = 'refund_cash';
        }

        $items = collect($validated['items'])
            ->map(function (array $item) use ($details, $returnedQtyMap) {
                $detail = $details->get((int) $item['transaction_detail_id']);

                if (! $detail) {
                    throw ValidationException::withMessages([
                        'items' => 'Ada item retur yang tidak cocok dengan transaksi asal.',
                    ]);
                }

                // P5-01: retur untuk item yang dijual sebagai varian Retail belum didukung
                // (restock dan margin di sini memakai data produk induk, bukan varian).
                if ($detail->product_variant_id !== null) {
                    throw ValidationException::withMessages([
                        'items' => 'Retur untuk item varian belum didukung di kartu ini.',
                    ]);
                }

                $qtyReturn = (int) ($item['qty_return'] ?? 0);

                if ($qtyReturn < 1) {
                    return null;
                }

                $qtyReturnedBefore = (int) ($returnedQtyMap[$detail->id] ?? 0);
                $remainingQty = (int) $detail->qty - $qtyReturnedBefore;

                if ($qtyReturn > $remainingQty) {
                    throw ValidationException::withMessages([
                        'items' => 'Qty retur melebihi sisa qty yang bisa diretur.',
                    ]);
                }

                if (blank($item['return_reason'] ?? null)) {
                    throw ValidationException::withMessages([
                        'items' => 'Alasan retur wajib diisi untuk setiap item yang diretur.',
                    ]);
                }

                return [
                    'transaction_detail_id' => $detail->id,
                    'product_id' => $detail->product_id,
                    'qty_sold' => (int) $detail->qty,
                    'qty_returned_before' => $qtyReturnedBefore,
                    'qty_return' => $qtyReturn,
                    // detail.price is the LINE total (after line promos); refund per unit, not per line (P3-06).
                    'unit_price' => $this->unitPrice($detail),
                    'subtotal' => $this->lineShare((int) $detail->price, $qtyReturn, (int) $detail->qty),
                    'return_reason' => trim($item['return_reason']),
                    'restock_to_inventory' => (bool) ($item['restock_to_inventory'] ?? true),
                ];
            })
            ->filter()
            ->values();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Pilih minimal satu item retur dengan qty lebih dari 0.',
            ]);
        }

        $totalReturnAmount = (int) $items->sum('subtotal');
        $settlement = $this->calculateSettlement($transaction, $totalReturnAmount, $returnType);

        return [
            'return_type' => $settlement['return_type'],
            'notes' => $validated['notes'] ?? null,
            'refund_amount' => $settlement['refund_amount'],
            'credited_amount' => $settlement['credited_amount'],
            'total_return_amount' => $totalReturnAmount,
            'items' => $items->all(),
        ];
    }

    private function calculateSettlement(Transaction $transaction, int $totalReturnAmount, string $returnType): array
    {
        $resolvedReturnType = ! $transaction->customer_id && $returnType === 'store_credit'
            ? 'refund_cash'
            : $returnType;

        $refundAmount = 0;
        $creditedAmount = 0;
        $receivableTotalAfter = null;

        if ($transaction->payment_method === 'pay_later' && $transaction->receivable) {
            $currentTotal = (int) $transaction->receivable->total;
            $paid = (int) $transaction->receivable->paid;
            $receivableTotalAfter = max(0, $currentTotal - $totalReturnAmount);
            $settlementAmount = max(0, $paid - $receivableTotalAfter);

            if ($resolvedReturnType === 'store_credit') {
                $creditedAmount = $settlementAmount;
            } else {
                $refundAmount = $settlementAmount;
            }
        } elseif ($transaction->payment_status === 'paid') {
            if ($resolvedReturnType === 'store_credit') {
                $creditedAmount = $totalReturnAmount;
            } else {
                $refundAmount = $totalReturnAmount;
            }
        }

        return [
            'return_type' => $resolvedReturnType,
            'refund_amount' => $refundAmount,
            'credited_amount' => $creditedAmount,
            'receivable_total_after' => $receivableTotalAfter,
        ];
    }

    private function determineReceivableStatus(int $total, int $paid, $dueDate): string
    {
        if ($paid >= $total) {
            return 'paid';
        }

        if ($paid > 0) {
            return 'partial';
        }

        if ($dueDate && now()->startOfDay()->gt($dueDate->copy()->startOfDay())) {
            return 'overdue';
        }

        return 'unpaid';
    }

    private function getCompletedReturnedQtyMap(int $transactionId, ?int $excludeSalesReturnId = null): Collection
    {
        return SalesReturnItem::query()
            ->selectRaw('transaction_detail_id, COALESCE(SUM(qty_return), 0) as total_qty')
            ->whereHas('salesReturn', function (Builder $query) use ($transactionId, $excludeSalesReturnId) {
                $query->where('transaction_id', $transactionId)
                    ->where('status', 'completed');

                if ($excludeSalesReturnId) {
                    $query->where('id', '!=', $excludeSalesReturnId);
                }
            })
            ->groupBy('transaction_detail_id')
            ->pluck('total_qty', 'transaction_detail_id');
    }

    private function generateCode(): string
    {
        do {
            $code = 'SR-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));
        } while (SalesReturn::withoutOutletScope()->where('code', $code)->exists());

        return $code;
    }

    /** Effective price of one unit on a sold line (`transaction_details.price` is the line total). */
    private function unitPrice(TransactionDetail $detail): int
    {
        return (int) round((int) $detail->price / max(1, (int) $detail->qty));
    }

    /** `$qty` of `$ofQty` units of `$amount`, rounded once so returning every unit gives back exactly `$amount`. */
    private function lineShare(int $amount, int $qty, int $ofQty): int
    {
        return (int) round($amount * $qty / max(1, $ofQty));
    }

    /**
     * Net sales value of `$qtyReturn` returned units (P3-06, finding F1): the line total minus the share of the
     * order's manual discount that checkout allocated to this line (same proportional rule as
     * CheckoutService::checkout), taken per unit. Used to reverse exactly the profit the sale recorded.
     */
    private function returnedNetSales(TransactionDetail $detail, int $qtyReturn): int
    {
        $transaction = $detail->transaction()->with('details:id,transaction_id,price')->first();
        $lineTotal = (int) $detail->price;
        $linesTotal = (int) ($transaction?->details->sum('price') ?? 0);
        $orderDiscount = (int) ($transaction?->discount ?? 0);

        $allocatedDiscount = $linesTotal > 0 ? (int) round($orderDiscount * $lineTotal / $linesTotal) : 0;
        $netLine = max(0, $lineTotal - $allocatedDiscount);

        return $this->lineShare($netLine, $qtyReturn, (int) $detail->qty);
    }
}
