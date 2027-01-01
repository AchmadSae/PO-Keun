<?php

namespace App\Domain\Core\Inventory\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Domain\Core\Inventory\Models\GoodsReceivingItem;
use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GoodsReceivingService
{
    public function __construct(
        private readonly StockMutationService $stockMutationService,
        private readonly AuditLogService $auditLogService
    ) {}

    public function generateDocumentNumber(): string
    {
        $prefix = 'GR-'.now()->format('Ymd').'-';
        // The number is unique over every outlet.
        $last = GoodsReceiving::withoutOutletScope()->where('document_number', 'like', $prefix.'%')
            ->orderByDesc('document_number')
            ->value('document_number');

        $next = $last ? (int) Str::afterLast($last, '-') + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function receiveById(int $purchaseOrderId, array $items, ?string $notes, int $userId): GoodsReceiving
    {
        return $this->receive(PurchaseOrder::findOrFail($purchaseOrderId), $items, $notes, $userId);
    }

    public function receive(PurchaseOrder $order, array $items, ?string $notes, int $userId): GoodsReceiving
    {
        return DB::transaction(function () use ($order, $items, $notes, $userId) {
            // Two receivings at once must not exceed the order together.
            PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertReceivable($order->refresh()->load('items.product'), $items);

            $receiving = GoodsReceiving::create([
                'purchase_order_id' => $order->id,
                'supplier_id' => $order->supplier_id,
                'document_number' => $this->generateDocumentNumber(),
                'notes' => $notes,
                'received_by' => $userId,
                'received_at' => now(),
            ]);

            foreach ($items as $item) {
                $poItem = $order->items()->findOrFail($item['purchase_order_item_id']);
                $qtyReceived = (int) $item['qty_received'];

                GoodsReceivingItem::create([
                    'goods_receiving_id' => $receiving->id,
                    'purchase_order_item_id' => $poItem->id,
                    'product_id' => $poItem->product_id,
                    'qty_received' => $qtyReceived,
                    'notes' => $item['notes'] ?? null,
                    'batch_number' => $item['batch_number'] ?? null,
                    'expiry_date' => $item['expiry_date'] ?? null,
                ]);

                $poItem->increment('qty_received', $qtyReceived);

                // ADR-0004: goods arrive in the outlet of the receiving document.
                $this->stockMutationService->recordPurchaseInbound(
                    product: $poItem->product,
                    goodsReceiving: $receiving,
                    qty: $qtyReceived,
                    notes: 'Penerimaan dari PO '.$order->document_number,
                    userId: $userId,
                );
            }

            $this->updateOrderStatus($order);

            if ($receiving->supplier_id) {
                $this->addToPayable($order, $receiving);
            }

            $this->auditLogService->log(
                event: 'goods_receiving.created',
                module: 'purchase',
                auditable: $receiving,
                description: 'Barang diterima dari PO '.$order->document_number,
                after: [
                    'document_number' => $receiving->document_number,
                    'purchase_order_id' => $order->id,
                    'total_items' => count($items),
                ],
                meta: ['goods_receiving_id' => $receiving->id],
            );

            return $receiving;
        });
    }

    private function updateOrderStatus(PurchaseOrder $order): void
    {
        $allFullyReceived = $order->items()->whereColumn('qty_received', '<', 'qty_ordered')->doesntExist();

        $status = $allFullyReceived ? 'completed' : 'partial_received';
        $updates = ['status' => $status];

        if ($status === 'completed') {
            $updates['completed_at'] = now();
        }

        $order->update($updates);
    }

    /** The order must be placed and still open, and every line must fit in what is still to come. */
    private function assertReceivable(PurchaseOrder $order, array $items): void
    {
        if (! in_array($order->status, PurchaseOrder::RECEIVABLE, true)) {
            throw ValidationException::withMessages(['purchase_order_id' => 'Barang hanya bisa diterima dari PO yang sudah dipesan dan belum selesai.']);
        }

        $received = [];
        foreach (array_values($items) as $index => $item) {
            $poItem = $order->items->firstWhere('id', (int) $item['purchase_order_item_id']);
            if (! $poItem) {
                throw ValidationException::withMessages(["items.{$index}.purchase_order_item_id" => 'Item tidak ditemukan di PO.']);
            }

            // One order line may arrive as several batches.
            $received[$poItem->id] = ($received[$poItem->id] ?? 0) + (int) $item['qty_received'];
            $title = $poItem->product?->title ?? $poItem->product_id;
            if ($received[$poItem->id] > $poItem->qty_ordered - $poItem->qty_received) {
                throw ValidationException::withMessages(["items.{$index}.qty_received" => "Qty diterima melebihi sisa pesanan {$title}."]);
            }

            if ($poItem->product?->requires_batch_tracking && (empty($item['batch_number']) || empty($item['expiry_date']))) {
                throw ValidationException::withMessages(["items.{$index}.batch_number" => "Nomor batch dan tanggal kedaluwarsa wajib diisi untuk {$title}."]);
            }
        }
    }

    /** One debt per order: every receiving adds its value, and what was already paid stays paid. */
    private function addToPayable(PurchaseOrder $order, GoodsReceiving $receiving): void
    {
        $value = $receiving->items()->with('purchaseOrderItem')->get()
            ->sum(fn (GoodsReceivingItem $item) => $item->qty_received * $item->purchaseOrderItem->unit_price);

        if ($value <= 0) {
            return;
        }

        $payable = Payable::query()->where('purchase_order_id', $order->id)->lockForUpdate()->first();
        $before = $payable?->only(['total', 'paid', 'status']);

        if ($payable) {
            $payable->total += $value;
            $payable->status = $payable->statusNow();
            $payable->save();
        } else {
            $payable = Payable::create([
                'purchase_order_id' => $order->id,
                'supplier_id' => $order->supplier_id,
                'document_number' => $receiving->document_number,
                'total' => $value,
                'paid' => 0,
                'due_date' => now()->addDays(30),
                'status' => 'unpaid',
                'note' => 'Otomatis dari penerimaan PO '.$order->document_number,
            ]);
        }

        $this->auditLogService->log(
            event: $before ? 'payable.increased_from_receiving' : 'payable.created_from_receiving',
            module: 'payable',
            auditable: $payable,
            description: ($before ? 'Hutang bertambah' : 'Hutang otomatis').' dari penerimaan PO '.$order->document_number,
            before: $before ?? [],
            after: [
                'payable_id' => $payable->id,
                'supplier_id' => $payable->supplier_id,
                'total' => $payable->total,
                'paid' => $payable->paid,
                'status' => $payable->status,
                'document_number' => $payable->document_number,
                'purchase_order_id' => $order->id,
            ],
            meta: ['goods_receiving_id' => $receiving->id],
        );
    }
}
