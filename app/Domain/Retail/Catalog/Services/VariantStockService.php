<?php

namespace App\Domain\Retail\Catalog\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Domain\Retail\Catalog\Models\ProductVariantOutletSetting;
use App\Domain\Retail\Catalog\Models\ProductVariantStockMutation;
use App\Domain\Shared\Outlet\CurrentOutlet;

/**
 * The only place a variant's stock changes (P5-01), mirroring Core\Inventory\StockMutationService
 * but in Retail's own ledger, so Core never has to know about variants to keep its stock
 * reconciliation (products.stock = sum of stock_mutations) correct — variant stock lives
 * entirely outside it.
 */
class VariantStockService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly CurrentOutlet $currentOutlet
    ) {}

    public function recordInitialStock(ProductVariant $variant, ?int $userId = null): ?ProductVariantStockMutation
    {
        $initialStock = (int) $variant->stock;

        if ($initialStock <= 0) {
            return null;
        }

        $outletId = $variant->outletSettings()->orderBy('id')->value('outlet_id');

        $mutation = ProductVariantStockMutation::create([
            'outlet_id' => $outletId,
            'product_variant_id' => $variant->id,
            'reference_type' => 'variant_create',
            'reference_id' => $variant->id,
            'mutation_type' => 'in',
            'qty' => $initialStock,
            'stock_before' => 0,
            'stock_after' => $initialStock,
            'notes' => 'Initial stock saat varian dibuat.',
            'created_by' => $userId,
        ]);

        $this->audit($variant, $mutation, 'Initial stock varian dicatat.', 0, $initialStock);

        return $mutation;
    }

    /** Sets the variant's stock at $outletId to $newStock (an admin correction, not a sale). */
    public function adjust(ProductVariant $variant, int $outletId, int $newStock, ?string $reason, ?int $userId = null): ?ProductVariantStockMutation
    {
        [$resolvedOutletId, $before, $after] = $this->move($variant, $outletId, setTo: $newStock);

        if ($before === $after) {
            return null;
        }

        $mutation = ProductVariantStockMutation::create([
            'outlet_id' => $resolvedOutletId,
            'product_variant_id' => $variant->id,
            'reference_type' => 'variant_adjustment',
            'reference_id' => $variant->id,
            'mutation_type' => 'adjustment',
            'qty' => abs($after - $before),
            'stock_before' => $before,
            'stock_after' => $after,
            'notes' => $reason ?: 'Penyesuaian stok varian.',
            'created_by' => $userId,
        ]);

        $this->audit($variant, $mutation, 'Stok varian disesuaikan.', $before, $after, $reason);

        return $mutation;
    }

    /** Stock leaving a variant through a sale; no audit row per line, the transaction is the record. */
    public function recordSale(
        ProductVariant $variant,
        int $transactionId,
        ?int $outletId,
        int $qty,
        ?string $invoice = null,
        ?int $userId = null
    ): ProductVariantStockMutation {
        [$resolvedOutletId, $before, $after] = $this->move($variant, $outletId, -$qty);

        return ProductVariantStockMutation::create([
            'outlet_id' => $resolvedOutletId,
            'product_variant_id' => $variant->id,
            'reference_type' => 'sale',
            'reference_id' => $transactionId,
            'mutation_type' => 'out',
            'qty' => $qty,
            'stock_before' => $before,
            'stock_after' => $after,
            'notes' => $invoice ? 'Penjualan '.$invoice : 'Penjualan',
            'created_by' => $userId,
        ]);
    }

    /**
     * Changes the variant's stock at $outletId by $delta (or sets it to $setTo) under a row lock,
     * and moves retail_product_variants.stock by the same amount.
     *
     * @return array{0: int, 1: int, 2: int} [outlet id, outlet stock before, outlet stock after]
     */
    private function move(ProductVariant $variant, ?int $outletId, int $delta = 0, ?int $setTo = null): array
    {
        $outletId ??= $this->currentOutlet->idOrDefault();

        ProductVariantOutletSetting::query()->insertOrIgnore([
            'product_variant_id' => $variant->id,
            'outlet_id' => $outletId,
            'stock' => 0,
            'available' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $setting = ProductVariantOutletSetting::query()
            ->where('product_variant_id', $variant->id)
            ->where('outlet_id', $outletId)
            ->lockForUpdate()
            ->firstOrFail();

        $before = (int) $setting->stock;
        $after = $setTo ?? $before + $delta;
        $difference = $after - $before;

        if ($difference !== 0) {
            $setting->update(['stock' => $after]);

            ProductVariant::query()->whereKey($variant->id)->increment('stock', $difference);
            $variant->setAttribute('stock', (int) $variant->stock + $difference);
            $variant->syncOriginalAttribute('stock');
        }

        return [$outletId, $before, $after];
    }

    private function audit(
        ProductVariant $variant,
        ProductVariantStockMutation $mutation,
        string $description,
        int $stockBefore,
        int $stockAfter,
        ?string $reason = null
    ): void {
        $base = array_filter([
            'product_variant_id' => $variant->id,
            'outlet_id' => $mutation->outlet_id,
            'reason' => $reason,
        ], fn ($value) => $value !== null);

        $this->auditLogService->log(
            event: 'variant_stock.adjusted',
            module: 'retail',
            auditable: $variant,
            description: $description,
            before: [...$base, 'stock_before' => $stockBefore, 'stock_after' => $stockBefore, 'difference' => 0],
            after: [...$base, 'stock_before' => $stockBefore, 'stock_after' => $stockAfter, 'difference' => $stockAfter - $stockBefore],
            meta: [
                'stock_mutation_id' => $mutation->id,
                'mutation_type' => $mutation->mutation_type,
                'qty' => (int) $mutation->qty,
            ],
        );
    }
}
