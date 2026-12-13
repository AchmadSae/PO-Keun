<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Inventory\Services\StockMutationService;
use App\Domain\Core\Sales\Models\Transaction;

/**
 * Takes sold quantities out of stock and writes one `sale` row per line to the stock ledger (P3-07),
 * so `products.stock` is always explained by `stock_mutations`. Used by the POS checkout and by the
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
            $product = $detail->product()->lockForUpdate()->first();

            if (! $product || $qty <= 0) {
                continue;
            }

            $stockBefore = (int) $product->stock;
            $stockAfter = $stockBefore - $qty;
            $product->forceFill(['stock' => $stockAfter])->save();

            $this->stockMutationService->recordSale(
                product: $product,
                transactionId: $transaction->id,
                qty: $qty,
                stockBefore: $stockBefore,
                stockAfter: $stockAfter,
                invoice: $transaction->invoice,
                userId: $userId,
            );
        }
    }
}
