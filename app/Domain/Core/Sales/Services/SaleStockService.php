<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Inventory\Services\StockMutationService;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Shared\Catalog\UnitLookup;
use App\Domain\Shared\Catalog\VariantLookup;

/**
 * Takes sold quantities out of stock and writes one `sale` row per line to the stock ledger (P3-07),
 * so the outlet's stock is always explained by `stock_mutations` (products.stock is the total). Used by the POS checkout and by the
 * deferred commit of paid QR/gateway orders. Callers run it inside their database transaction.
 *
 * P5-01: a line sold as a Retail variant deducts from the variant's own ledger instead (the
 * parent product's stock is not touched once it has variants), via VariantLookup so Core does
 * not import Retail.
 *
 * P5-02: a line sold by an alternate unit (e.g. "Dus") still deducts from the SAME product's
 * base-unit stock, scaled by the unit's conversion factor — there is no separate ledger for units.
 */
class SaleStockService
{
    public function __construct(
        private readonly StockMutationService $stockMutationService,
        private readonly VariantLookup $variantLookup,
        private readonly UnitLookup $unitLookup
    ) {}

    public function commit(Transaction $transaction, ?int $userId = null): void
    {
        $transaction->loadMissing('details');

        foreach ($transaction->details as $detail) {
            $qty = (int) $detail->qty;

            if ($qty <= 0) {
                continue;
            }

            if ($detail->product_variant_id) {
                $this->variantLookup->deductForSale(
                    productVariantId: $detail->product_variant_id,
                    transactionId: $transaction->id,
                    outletId: $transaction->outlet_id,
                    qty: $qty,
                    invoice: $transaction->invoice,
                    userId: $userId,
                );

                continue;
            }

            $product = $detail->product;

            if (! $product) {
                continue;
            }

            if ($detail->product_unit_id) {
                $unit = $this->unitLookup->get($detail->product_unit_id);
                $qty *= max(1, (int) ($unit['conversion_factor'] ?? 1));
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
