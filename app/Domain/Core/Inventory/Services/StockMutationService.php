<?php

namespace App\Domain\Core\Inventory\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Inventory\Models\StockOpname;
use App\Domain\Core\Inventory\Models\StockTransfer;
use App\Domain\Core\Purchasing\Models\SupplierReturn;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Shared\Outlet\CurrentOutlet;

/**
 * The only place stock changes (ADR-0004, P3-07). Every movement:
 *
 *  1. locks the product's row in product_outlet_settings for that outlet and changes its stock,
 *  2. moves products.stock (the tenant-wide total) by the same amount,
 *  3. writes one stock_mutations row with the outlet and the outlet's stock before/after.
 *
 * So per outlet, stock = the sum of that outlet's ledger, and products.stock = the sum over outlets.
 * Callers run these inside their database transaction.
 */
class StockMutationService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly CurrentOutlet $currentOutlet
    ) {}

    /** Ledger row for the stock a new product starts with (placed in its outlet by Product::created). */
    public function recordInitialStock(Product $product, ?int $userId = null): ?StockMutation
    {
        $initialStock = (int) $product->stock;

        if ($initialStock <= 0) {
            return null;
        }

        $outletId = $product->outletSettings()->orderBy('id')->value('outlet_id');

        $mutation = StockMutation::create([
            'outlet_id' => $outletId,
            'product_id' => $product->id,
            'reference_type' => 'product_create',
            'reference_id' => $product->id,
            'mutation_type' => 'in',
            'qty' => $initialStock,
            'stock_before' => 0,
            'stock_after' => $initialStock,
            'notes' => 'Initial stock saat produk dibuat.',
            'created_by' => $userId,
        ]);

        $this->audit($product, $mutation, 'Initial stock produk dicatat.', 0, $initialStock, 'Initial stock saat produk dibuat.', 'product:'.$product->id, [
            'reference_type' => $mutation->reference_type,
            'reference_id' => $mutation->reference_id,
        ]);

        return $mutation;
    }

    /** Sets the outlet's stock to the counted quantity. */
    public function recordStockOpnameAdjustment(
        Product $product,
        StockOpname $stockOpname,
        int $physicalStock,
        ?string $reason,
        ?int $userId = null
    ): ?StockMutation {
        [$outletId, $stockBefore, $stockAfter] = $this->move($product, $stockOpname->outlet_id, setTo: $physicalStock);

        if ($stockBefore === $stockAfter) {
            return null;
        }

        $mutation = StockMutation::create([
            'outlet_id' => $outletId,
            'product_id' => $product->id,
            'reference_type' => 'stock_opname',
            'reference_id' => $stockOpname->id,
            'mutation_type' => 'adjustment',
            'qty' => abs($stockAfter - $stockBefore),
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'notes' => $reason ?: 'Adjustment dari stock opname.',
            'created_by' => $userId,
        ]);

        $this->audit($product, $mutation, 'Stok produk disesuaikan melalui stock opname.', $stockBefore, $stockAfter, $reason ?: 'Adjustment dari stock opname.', $stockOpname->code, [
            'stock_opname_id' => $stockOpname->id,
            'stock_opname_code' => $stockOpname->code,
        ]);

        return $mutation;
    }

    /** Puts returned units back into the outlet of the return. */
    public function recordSalesReturnRestock(
        Product $product,
        SalesReturn $salesReturn,
        int $qty,
        ?string $reason,
        ?int $userId = null
    ): ?StockMutation {
        if ($qty <= 0) {
            return null;
        }

        [$outletId, $stockBefore, $stockAfter] = $this->move($product, $salesReturn->outlet_id, $qty);

        $mutation = StockMutation::create([
            'outlet_id' => $outletId,
            'product_id' => $product->id,
            'reference_type' => 'sales_return',
            'reference_id' => $salesReturn->id,
            'mutation_type' => 'in',
            'qty' => $qty,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'notes' => $reason ?: 'Restock dari retur penjualan.',
            'created_by' => $userId,
        ]);

        $this->audit($product, $mutation, 'Stok produk bertambah dari restock retur penjualan.', $stockBefore, $stockAfter, $reason ?: 'Restock dari retur penjualan.', $salesReturn->code, [
            'sales_return_id' => $salesReturn->id,
            'sales_return_code' => $salesReturn->code,
        ]);

        return $mutation;
    }

    /** Stock leaving through the replacement item of an exchange return (P5-04). */
    public function recordSalesReturnExchangeOut(
        Product $product,
        SalesReturn $salesReturn,
        int $qty,
        ?int $userId = null
    ): StockMutation {
        [$outletId, $stockBefore, $stockAfter] = $this->move($product, $salesReturn->outlet_id, -$qty);

        $mutation = StockMutation::create([
            'outlet_id' => $outletId,
            'product_id' => $product->id,
            'reference_type' => 'sales_return_exchange',
            'reference_id' => $salesReturn->id,
            'mutation_type' => 'out',
            'qty' => $qty,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'notes' => 'Barang pengganti tukar retur '.$salesReturn->code,
            'created_by' => $userId,
        ]);

        $this->audit($product, $mutation, 'Stok keluar untuk barang pengganti tukar retur '.$salesReturn->code, $stockBefore, $stockAfter, null, $salesReturn->code, [
            'sales_return_id' => $salesReturn->id,
            'document_number' => $salesReturn->code,
        ]);

        return $mutation;
    }

    public function recordPurchaseInbound(
        Product $product,
        GoodsReceiving $goodsReceiving,
        int $qty,
        ?string $notes = null,
        ?int $userId = null
    ): StockMutation {
        [$outletId, $stockBefore, $stockAfter] = $this->move($product, $goodsReceiving->outlet_id, $qty);

        $mutation = StockMutation::create([
            'outlet_id' => $outletId,
            'product_id' => $product->id,
            'reference_type' => 'goods_receiving',
            'reference_id' => $goodsReceiving->id,
            'mutation_type' => 'in',
            'qty' => $qty,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'notes' => $notes ?: 'Stok masuk dari penerimaan barang.',
            'created_by' => $userId,
        ]);

        $this->audit($product, $mutation, 'Stok masuk dari penerimaan barang '.$goodsReceiving->document_number, $stockBefore, $stockAfter, null, $goodsReceiving->document_number, [
            'goods_receiving_id' => $goodsReceiving->id,
            'document_number' => $goodsReceiving->document_number,
        ]);

        return $mutation;
    }

    public function recordSupplierReturnOut(
        Product $product,
        SupplierReturn $supplierReturn,
        int $qty,
        ?string $notes = null,
        ?int $userId = null
    ): StockMutation {
        [$outletId, $stockBefore, $stockAfter] = $this->move($product, $supplierReturn->outlet_id, -$qty);

        $mutation = StockMutation::create([
            'outlet_id' => $outletId,
            'product_id' => $product->id,
            'reference_type' => 'supplier_return',
            'reference_id' => $supplierReturn->id,
            'mutation_type' => 'out',
            'qty' => $qty,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'notes' => $notes ?: 'Retur barang ke supplier.',
            'created_by' => $userId,
        ]);

        $this->audit($product, $mutation, 'Stok keluar dari retur supplier '.$supplierReturn->document_number, $stockBefore, $stockAfter, null, $supplierReturn->document_number, [
            'supplier_return_id' => $supplierReturn->id,
            'document_number' => $supplierReturn->document_number,
        ]);

        return $mutation;
    }

    /**
     * Stock leaving through a sale (POS checkout or a paid QR/gateway order), P3-07.
     * Takes the transaction id and outlet, not the model, so Inventory does not depend on Sales models.
     * No audit row per line: the transaction itself is the business record of the sale.
     */
    public function recordSale(
        Product $product,
        int $transactionId,
        ?int $outletId,
        int $qty,
        ?string $invoice = null,
        ?int $userId = null
    ): StockMutation {
        [$outletId, $stockBefore, $stockAfter] = $this->move($product, $outletId, -$qty);

        return StockMutation::create([
            'outlet_id' => $outletId,
            'product_id' => $product->id,
            'reference_type' => 'sale',
            'reference_id' => $transactionId,
            'mutation_type' => 'out',
            'qty' => $qty,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'notes' => $invoice ? 'Penjualan '.$invoice : 'Penjualan',
            'created_by' => $userId,
        ]);
    }

    /** Stock leaving the source outlet of a transfer (P5-03). */
    public function recordStockTransferOut(
        Product $product,
        StockTransfer $stockTransfer,
        int $qty,
        ?int $userId = null
    ): StockMutation {
        [$outletId, $stockBefore, $stockAfter] = $this->move($product, $stockTransfer->from_outlet_id, -$qty);

        $mutation = StockMutation::create([
            'outlet_id' => $outletId,
            'product_id' => $product->id,
            'reference_type' => 'stock_transfer',
            'reference_id' => $stockTransfer->id,
            'mutation_type' => 'out',
            'qty' => $qty,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'notes' => 'Transfer keluar '.$stockTransfer->code,
            'created_by' => $userId,
        ]);

        $this->audit($product, $mutation, 'Stok keluar untuk transfer '.$stockTransfer->code, $stockBefore, $stockAfter, null, $stockTransfer->code, [
            'stock_transfer_id' => $stockTransfer->id,
            'document_number' => $stockTransfer->code,
        ]);

        return $mutation;
    }

    /** Stock arriving at the destination outlet of a transfer (P5-03). */
    public function recordStockTransferIn(
        Product $product,
        StockTransfer $stockTransfer,
        int $qty,
        ?int $userId = null
    ): StockMutation {
        [$outletId, $stockBefore, $stockAfter] = $this->move($product, $stockTransfer->to_outlet_id, $qty);

        $mutation = StockMutation::create([
            'outlet_id' => $outletId,
            'product_id' => $product->id,
            'reference_type' => 'stock_transfer',
            'reference_id' => $stockTransfer->id,
            'mutation_type' => 'in',
            'qty' => $qty,
            'stock_before' => $stockBefore,
            'stock_after' => $stockAfter,
            'notes' => 'Transfer masuk '.$stockTransfer->code,
            'created_by' => $userId,
        ]);

        $this->audit($product, $mutation, 'Stok masuk dari transfer '.$stockTransfer->code, $stockBefore, $stockAfter, null, $stockTransfer->code, [
            'stock_transfer_id' => $stockTransfer->id,
            'document_number' => $stockTransfer->code,
        ]);

        return $mutation;
    }

    /**
     * Changes the product's stock at $outletId by $delta (or sets it to $setTo) under a row lock,
     * and moves products.stock by the same amount.
     *
     * @return array{0: int, 1: int, 2: int} [outlet id, outlet stock before, outlet stock after]
     */
    private function move(Product $product, ?int $outletId, int $delta = 0, ?int $setTo = null): array
    {
        $outletId ??= $this->currentOutlet->idOrDefault();

        ProductOutletSetting::query()->insertOrIgnore([
            'product_id' => $product->id,
            'outlet_id' => $outletId,
            'stock' => 0,
            'available' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $setting = ProductOutletSetting::query()
            ->where('product_id', $product->id)
            ->where('outlet_id', $outletId)
            ->lockForUpdate()
            ->firstOrFail();

        $before = (int) $setting->stock;
        $after = $setTo ?? $before + $delta;
        $difference = $after - $before;

        if ($difference !== 0) {
            $setting->update(['stock' => $after]);

            Product::query()->whereKey($product->id)->increment('stock', $difference);
            $product->setAttribute('stock', (int) $product->stock + $difference);
            $product->syncOriginalAttribute('stock');
        }

        return [$outletId, $before, $after];
    }

    private function audit(
        Product $product,
        StockMutation $mutation,
        string $description,
        int $stockBefore,
        int $stockAfter,
        ?string $reason,
        ?string $reference,
        array $meta
    ): void {
        $base = array_filter([
            'product_id' => $product->id,
            'outlet_id' => $mutation->outlet_id,
            'reason' => $reason,
            'reference' => $reference,
        ], fn ($value) => $value !== null);

        $this->auditLogService->log(
            event: 'stock.adjusted',
            module: 'stock',
            auditable: $product,
            description: $description,
            before: [...$base, 'stock_before' => $stockBefore, 'stock_after' => $stockBefore, 'difference' => 0],
            after: [...$base, 'stock_before' => $stockBefore, 'stock_after' => $stockAfter, 'difference' => $stockAfter - $stockBefore],
            meta: [
                'stock_mutation_id' => $mutation->id,
                ...$meta,
                'mutation_type' => $mutation->mutation_type,
                'qty' => (int) $mutation->qty,
            ],
        );
    }
}
