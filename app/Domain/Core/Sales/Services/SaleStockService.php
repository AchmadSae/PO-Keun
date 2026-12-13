<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Inventory\Services\StockMutationService;
use App\Domain\Core\Sales\Models\Transaction;

/**
 * Takes sold quantities out of stock and writes one `sale` row per line to the stock ledger (P3-07),
 * so the outlet's stock is always explained by `stock_mutations` (products.stock is the total). Used by the POS checkout and by the
 * deferred commit of paid QR/gateway orders. Callers run it inside their database transaction.
 */
class SaleStockService
{
    public function __construct(
        private readonly StockMutationService $stockMutationService
    ) {}

    public function commit(Transaction $transaction, ?int $userId = null): void
    {
        $transaction->loadMissing('details');

        foreach ($transaction->details as $detail) {
            $qty = (int) $detail->qty;
            $product = $detail->product;

            if (! $product || $qty <= 0) {
                continue;
            }

            // ADR-0004: stock leaves the outlet the sale belongs to.
            $this->stockMutationService->recordSale(
                product: $product,
                transactionId: $transaction->id,
                outletId: $transaction->outlet_id,
                qty: $qty,
                invoice: $transaction->invoice,
                userId: $userId,
            );
        }
    }
}
