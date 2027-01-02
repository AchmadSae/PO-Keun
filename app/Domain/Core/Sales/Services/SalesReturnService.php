<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Cashier\Services\CashierShiftService;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\CustomerCredit;
use App\Domain\Core\Inventory\Services\StockMutationService;
use App\Domain\Core\Sales\Models\Profit;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\SalesReturnItem;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Models\TransactionDetail;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Catalog\VariantLookup;
use App\Domain\Shared\Sales\LineExtras;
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
        private readonly CapabilityChecker $capabilities,
        private readonly VariantLookup $variantLookup,
        private readonly LineExtras $lineExtras,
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
                'total_exchange_amount' => $payload['total_exchange_amount'],
                'extra_payment_amount' => $payload['extra_payment_amount'],
                'notes' => $payload['notes'],
            ]);

            $salesReturn->items()->createMany($payload['items']);
            $salesReturn->exchangeItems()->createMany($payload['exchange_items']);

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
                'total_exchange_amount' => $payload['total_exchange_amount'],
                'extra_payment_amount' => $payload['extra_payment_amount'],
                'notes' => $payload['notes'],
            ]);

            $salesReturn->items()->delete();
            $salesReturn->items()->createMany($payload['items']);

            $salesReturn->exchangeItems()->delete();
            $salesReturn->exchangeItems()->createMany($payload['exchange_items']);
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

            // Read again under a row lock: a second click must not restock and refund twice.
            if (! SalesReturn::query()->lockForUpdate()->findOrFail($salesReturn->id)->isDraft()) {
                throw ValidationException::withMessages([
                    'sales_return' => 'Retur penjualan yang sudah selesai tidak dapat diubah lagi.',
                ]);
            }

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
                'exchangeItems.product',
            ]);

            if ($salesReturn->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'sales_return' => 'Draft retur belum memiliki item.',
                ]);
            }

            if ($salesReturn->return_type === 'exchange' && $salesReturn->exchangeItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'sales_return' => 'Draft tukar barang belum memiliki barang pengganti.',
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

            // Validate every exchange item has enough stock BEFORE any mutation is applied (atomicity).
            foreach ($salesReturn->exchangeItems as $exchangeItem) {
                if (! $exchangeItem->product || $exchangeItem->product->stockAt($salesReturn->outlet_id) < $exchangeItem->qty) {
                    throw ValidationException::withMessages([
                        'sales_return' => 'Stok barang pengganti tidak mencukupi di outlet ini.',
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

            // Each replacement item is a new "forward" sale: stock out + its own positive margin.
            foreach ($salesReturn->exchangeItems as $exchangeItem) {
                $this->stockMutationService->recordSalesReturnExchangeOut(
                    product: $exchangeItem->product,
                    salesReturn: $salesReturn,
                    qty: (int) $exchangeItem->qty,
                    userId: $userId,
                );

                $buyPrice = (int) ($exchangeItem->product?->buy_price ?? 0);
                $margin = ((int) $exchangeItem->unit_price - $buyPrice) * (int) $exchangeItem->qty;

                Profit::create([
                    'outlet_id' => $salesReturn->outlet_id,
                    'transaction_id' => $salesReturn->transaction_id,
                    'total' => $margin,
                ]);
            }

            $salesReturn->loadMissing('transaction.receivable');

            // Exchange's settlement is computed and trusted at draft time (prepareExchangePayload);
            // calculateSettlement() does not know about it and pay_later is out of scope for exchange.
            if ($salesReturn->return_type === 'exchange') {
                $salesReturn->update([
                    'cashier_shift_id' => $activeShift->id,
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);
            } else {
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
            }

            // credited_amount is only ever set when the settlement truly is store credit
            // (plain store_credit returns, or an exchange whose net difference is credited).
            if ($salesReturn->customer_id && $salesReturn->credited_amount > 0) {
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

        $lineTotals = $this->lineTotals($transaction->details);

        $returnType = $validated['return_type'];

        // Only store_credit needs a customer to settle against; exchange does not.
        if (! $transaction->customer_id && $returnType === 'store_credit') {
            $returnType = 'refund_cash';
        }

        $items = collect($validated['items'])
            ->map(function (array $item) use ($details, $returnedQtyMap, $lineTotals) {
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
                    // The LINE total (after line promos, with modifiers); refund per unit, not per line (P3-06).
                    'unit_price' => $this->lineShare($lineTotals[$detail->id], 1, (int) $detail->qty),
                    'subtotal' => $this->lineShare($lineTotals[$detail->id], $qtyReturn, (int) $detail->qty),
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

        if ($returnType === 'exchange') {
            return $this->prepareExchangePayload($transaction, $validated, $items->all(), $totalReturnAmount);
        }

        $settlement = $this->calculateSettlement($transaction, $totalReturnAmount, $returnType);

        return [
            'return_type' => $settlement['return_type'],
            'notes' => $validated['notes'] ?? null,
            'refund_amount' => $settlement['refund_amount'],
            'credited_amount' => $settlement['credited_amount'],
            'total_return_amount' => $totalReturnAmount,
            'items' => $items->all(),
            'exchange_items' => [],
            'total_exchange_amount' => 0,
            'extra_payment_amount' => 0,
        ];
    }

    /**
     * P5-04: tukar barang (retail_store only). Returned items settle against replacement
     * items' value instead of a plain refund/credit — net difference becomes an extra cash
     * payment (replacement pricier) or a refund/credit (replacement cheaper). pay_later
     * transactions are out of scope so the result here can be trusted as-is at complete() time.
     */
    private function prepareExchangePayload(Transaction $transaction, array $validated, array $items, int $totalReturnAmount): array
    {
        if ($this->capabilities->profile() !== 'retail_store') {
            throw ValidationException::withMessages([
                'return_type' => 'Tukar barang hanya tersedia untuk outlet berprofil retail_store.',
            ]);
        }

        if ($transaction->payment_method === 'pay_later') {
            throw ValidationException::withMessages([
                'return_type' => 'Tukar barang tidak didukung untuk transaksi bayar nanti (pay_later).',
            ]);
        }

        $exchangeInput = collect($validated['exchange_items'] ?? []);
        $exchangeProductIds = $exchangeInput->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        $variantProductIds = $this->variantLookup->productIdsWithVariants($exchangeProductIds);
        $products = Product::query()->whereIn('id', $exchangeProductIds)->get()->keyBy('id');

        $exchangeItems = $exchangeInput
            ->map(function (array $item) use ($products, $variantProductIds, $transaction) {
                $productId = (int) $item['product_id'];
                $product = $products->get($productId);

                if (! $product) {
                    throw ValidationException::withMessages([
                        'exchange_items' => 'Ada barang pengganti yang tidak ditemukan.',
                    ]);
                }

                if (in_array($productId, $variantProductIds, true)) {
                    throw ValidationException::withMessages([
                        'exchange_items' => 'Barang pengganti dengan varian belum didukung di kartu ini.',
                    ]);
                }

                $qty = (int) $item['qty'];
                $unitPrice = $product->priceAt($transaction->outlet_id);

                return [
                    'product_id' => $productId,
                    'qty' => $qty,
                    'unit_price' => $unitPrice,
                    'subtotal' => $unitPrice * $qty,
                ];
            })
            ->values();

        if ($exchangeItems->isEmpty()) {
            throw ValidationException::withMessages([
                'exchange_items' => 'Pilih minimal satu barang pengganti untuk tukar barang.',
            ]);
        }

        $totalExchangeAmount = (int) $exchangeItems->sum('subtotal');
        $net = $totalExchangeAmount - $totalReturnAmount;

        $refundAmount = 0;
        $creditedAmount = 0;
        $extraPaymentAmount = 0;

        if ($net > 0) {
            $extraPaymentAmount = $net;
        } elseif ($net < 0) {
            $exchangeRefundType = $transaction->customer_id
                ? ($validated['exchange_refund_type'] ?? 'refund_cash')
                : 'refund_cash';

            if ($exchangeRefundType === 'store_credit') {
                $creditedAmount = abs($net);
            } else {
                $refundAmount = abs($net);
            }
        }

        return [
            'return_type' => 'exchange',
            'notes' => $validated['notes'] ?? null,
            'refund_amount' => $refundAmount,
            'credited_amount' => $creditedAmount,
            'total_return_amount' => $totalReturnAmount,
            'items' => $items,
            'exchange_items' => $exchangeItems->all(),
            'total_exchange_amount' => $totalExchangeAmount,
            'extra_payment_amount' => $extraPaymentAmount,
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

    /**
     * What the customer paid per sold line before order discounts: the line total plus its modifiers (P7-07.2).
     *
     * @param  Collection<int, TransactionDetail>  $details
     * @return array<int, int> transaction detail id => amount
     */
    public function lineTotals(Collection $details): array
    {
        $extras = $this->lineExtras->forSoldLines($details->pluck('id')->all());

        return $details->mapWithKeys(fn (TransactionDetail $detail) => [
            $detail->id => (int) $detail->price + $extras[$detail->id]['modifier_total'],
        ])->all();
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
        $lineTotals = $this->lineTotals($transaction?->details ?? collect([$detail]));
        $lineTotal = $lineTotals[$detail->id];
        $linesTotal = array_sum($lineTotals);
        $orderDiscount = (int) ($transaction?->discount ?? 0);

        $allocatedDiscount = $linesTotal > 0 ? (int) round($orderDiscount * $lineTotal / $linesTotal) : 0;
        $netLine = max(0, $lineTotal - $allocatedDiscount);

        return $this->lineShare($netLine, $qtyReturn, (int) $detail->qty);
    }
}
