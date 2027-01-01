<?php

namespace App\Domain\Core\Purchasing\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Domain\Core\Inventory\Services\StockMutationService;
use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\SupplierReturn;
use App\Domain\Core\Purchasing\Models\SupplierReturnItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplierReturnService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly StockMutationService $stockMutationService
    ) {}

    public function generateDocumentNumber(): string
    {
        $prefix = 'SR-'.now()->format('Ymd').'-';
        // The number is unique over every outlet.
        $last = SupplierReturn::withoutOutletScope()->where('document_number', 'like', $prefix.'%')
            ->orderByDesc('document_number')
            ->value('document_number');

        $next = $last ? (int) Str::afterLast($last, '-') + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /** Receivings of a supplier at the current outlet, to return goods from. */
    public function receivingsOf(int $supplierId): Collection
    {
        return GoodsReceiving::with([
            'supplier:id,name',
            'items.product:id,title,sku',
            'items.purchaseOrderItem:id,unit_price',
        ])->where('supplier_id', $supplierId)
            ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', ['ordered', 'partial_received', 'completed']))
            ->orderByDesc('received_at')
            ->get();
    }

    public function createReturn(array $data, array $items, int $userId): SupplierReturn
    {
        // Outlet scoped: a receiving of another outlet does not exist here.
        if (($data['goods_receiving_id'] ?? null) !== null && GoodsReceiving::query()->whereKey($data['goods_receiving_id'])->doesntExist()) {
            throw ValidationException::withMessages(['goods_receiving_id' => 'Penerimaan barang tidak ditemukan di outlet ini.']);
        }

        return DB::transaction(function () use ($data, $items, $userId) {
            $return = SupplierReturn::create([
                'supplier_id' => $data['supplier_id'] ?? null,
                'goods_receiving_id' => $data['goods_receiving_id'] ?? null,
                'payable_id' => $data['payable_id'] ?? null,
                'document_number' => $this->generateDocumentNumber(),
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            foreach ($items as $item) {
                SupplierReturnItem::create([
                    'supplier_return_id' => $return->id,
                    'goods_receiving_item_id' => $item['goods_receiving_item_id'] ?? null,
                    'product_id' => $item['product_id'],
                    'qty_returned' => $item['qty_returned'],
                    'unit_price' => $item['unit_price'] ?? 0,
                    'reason' => $item['reason'] ?? null,
                    'notes' => $item['notes'] ?? null,
                ]);
            }

            $this->auditLogService->log(
                event: 'supplier_return.created',
                module: 'purchase',
                auditable: $return,
                description: 'Supplier return '.$return->document_number.' dibuat.',
                after: [
                    'document_number' => $return->document_number,
                    'supplier_id' => $return->supplier_id,
                    'status' => 'draft',
                    'total_items' => count($items),
                ],
                meta: ['supplier_return_id' => $return->id],
            );

            return $return;
        });
    }

    public function complete(SupplierReturn $return): void
    {
        DB::transaction(function () use ($return) {
            $this->lockDraft($return, 'Hanya retur dengan status draft yang bisa diselesaikan.');
            $return->load('items');

            foreach ($return->items as $item) {
                // ADR-0004: stock leaves the outlet of the supplier return document.
                $this->stockMutationService->recordSupplierReturnOut(
                    product: $item->product,
                    supplierReturn: $return,
                    qty: (int) $item->qty_returned,
                    notes: $item->reason ?? 'Retur barang ke supplier',
                    userId: $return->created_by,
                );
            }

            $payable = $return->payable_id ? Payable::query()->lockForUpdate()->find($return->payable_id) : null;
            if ($payable) {
                $returnAmount = $return->items->sum(fn ($i) => $i->qty_returned * $i->unit_price);
                $payable->total = max(0, $payable->total - $returnAmount);
                if ($payable->total <= 0) {
                    $payable->total = 0;
                    $payable->status = 'paid';
                } elseif ($payable->paid > 0) {
                    $payable->status = $payable->paid >= $payable->total ? 'paid' : 'partial';
                }
                $payable->save();
            }

            $return->update([
                'status' => 'completed',
                'returned_at' => now(),
            ]);

            $this->auditLogService->log(
                event: 'supplier_return.completed',
                module: 'purchase',
                auditable: $return,
                description: 'Supplier return '.$return->document_number.' diselesaikan. Stok dikurangi dan hutang dikoreksi.',
                after: ['status' => 'completed'],
                meta: ['supplier_return_id' => $return->id],
            );
        });
    }

    public function cancel(SupplierReturn $return): void
    {
        DB::transaction(function () use ($return) {
            $this->lockDraft($return, 'Retur tidak dapat dibatalkan.');
            $return->update(['status' => 'cancelled']);

            $this->auditLogService->log(
                event: 'supplier_return.cancelled',
                module: 'purchase',
                auditable: $return,
                description: 'Supplier return '.$return->document_number.' dibatalkan.',
                after: ['status' => 'cancelled'],
                meta: ['supplier_return_id' => $return->id],
            );
        });
    }

    /** Locks the return, so a double click cannot take the stock out twice. */
    private function lockDraft(SupplierReturn $return, string $message): void
    {
        SupplierReturn::query()->whereKey($return->id)->lockForUpdate()->firstOrFail();

        if ($return->refresh()->status !== 'draft') {
            throw ValidationException::withMessages(['supplier_return' => $message]);
        }
    }
}
