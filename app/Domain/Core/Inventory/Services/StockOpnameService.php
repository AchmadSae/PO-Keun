<?php

namespace App\Domain\Core\Inventory\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Models\StockOpname;
use App\Domain\Core\Inventory\Models\StockOpnameItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** A stock count at one outlet: draft, counted per product, then finalized once. Used by the dashboard and /api/v1. */
class StockOpnameService
{
    public function __construct(
        private readonly StockMutationService $stockMutationService,
        private readonly AuditLogService $auditLogService
    ) {}

    public function create(?string $notes, ?int $userId): StockOpname
    {
        return StockOpname::create([
            'code' => $this->generateCode(),
            'notes' => $notes,
            'status' => 'draft',
            'created_by' => $userId,
        ]);
    }

    public function update(StockOpname $stockOpname, array $data): void
    {
        $this->onDraft($stockOpname, fn () => $stockOpname->update($data));
    }

    public function addProduct(StockOpname $stockOpname, int $productId): StockOpnameItem
    {
        return $this->onDraft($stockOpname, function () use ($stockOpname, $productId) {
            $product = Product::findOrFail($productId);

            if ($stockOpname->items()->where('product_id', $product->id)->exists()) {
                throw ValidationException::withMessages([
                    'product_id' => 'Produk sudah ada di sesi stock opname ini.',
                ]);
            }

            return $stockOpname->items()->create([
                'product_id' => $product->id,
                // ADR-0004: the count is of the opname's outlet.
                'system_stock' => $product->stockAt($stockOpname->outlet_id),
            ]);
        });
    }

    public function countItem(StockOpname $stockOpname, StockOpnameItem $item, ?int $physicalStock, ?string $reason): void
    {
        abort_if($item->stock_opname_id !== $stockOpname->id, 404);

        $this->onDraft($stockOpname, function () use ($item, $physicalStock, $reason) {
            $difference = $physicalStock !== null ? $physicalStock - $item->system_stock : null;

            if ($difference !== null && $difference !== 0 && blank($reason)) {
                throw ValidationException::withMessages([
                    'adjustment_reason' => 'Alasan adjustment wajib diisi jika ada selisih stok.',
                ]);
            }

            $item->update([
                'physical_stock' => $physicalStock,
                'difference' => $difference,
                'adjustment_reason' => $difference === 0 ? null : $reason,
            ]);
        });
    }

    public function finalize(StockOpname $stockOpname, ?int $userId): void
    {
        $this->onDraft($stockOpname, function () use ($stockOpname, $userId) {
            $stockOpname->load('items.product');

            foreach ($stockOpname->items as $item) {
                if ($item->difference !== null && $item->difference !== 0 && blank($item->adjustment_reason)) {
                    throw ValidationException::withMessages([
                        'finalize' => 'Masih ada item selisih yang belum memiliki alasan adjustment.',
                    ]);
                }
            }

            foreach ($stockOpname->items as $item) {
                if ($item->physical_stock === null || ! $item->product) {
                    continue;
                }

                $this->stockMutationService->recordStockOpnameAdjustment(
                    product: $item->product,
                    stockOpname: $stockOpname,
                    physicalStock: (int) $item->physical_stock,
                    reason: $item->adjustment_reason,
                    userId: $userId,
                );
            }

            $stockOpname->update([
                'status' => 'finalized',
                'finalized_by' => $userId,
                'finalized_at' => now(),
            ]);

            $this->auditLogService->log(
                event: 'stock.opname.finalized',
                module: 'stock',
                auditable: $stockOpname,
                description: 'Stock opname difinalisasi.',
                before: ['status' => 'draft'],
                after: ['status' => $stockOpname->status],
                meta: [
                    'code' => $stockOpname->code,
                    'notes' => $stockOpname->notes,
                    'items' => $stockOpname->items->map(fn (StockOpnameItem $item) => [
                        'product_id' => $item->product_id,
                        'product_title' => $item->product?->title,
                        'stock_before' => (int) $item->system_stock,
                        'stock_after' => $item->physical_stock !== null ? (int) $item->physical_stock : null,
                        'difference' => $item->difference !== null ? (int) $item->difference : null,
                        'reason' => $item->adjustment_reason,
                        'reference' => $stockOpname->code,
                    ])->values()->all(),
                ],
            );
        });
    }

    /** Locks the count, so a second click or another user cannot change or finalize it at the same time. */
    private function onDraft(StockOpname $stockOpname, callable $change): mixed
    {
        return DB::transaction(function () use ($stockOpname, $change) {
            StockOpname::query()->whereKey($stockOpname->id)->lockForUpdate()->firstOrFail();

            if (! $stockOpname->refresh()->isDraft()) {
                throw ValidationException::withMessages([
                    'stock_opname' => 'Sesi stock opname yang sudah final tidak dapat diubah.',
                ]);
            }

            return $change();
        });
    }

    private function generateCode(): string
    {
        do {
            $code = 'SO-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));
        } while (StockOpname::withoutOutletScope()->where('code', $code)->exists());

        return $code;
    }
}
