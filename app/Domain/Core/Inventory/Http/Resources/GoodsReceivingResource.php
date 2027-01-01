<?php

namespace App\Domain\Core\Inventory\Http\Resources;

use App\Domain\Core\Inventory\Models\GoodsReceiving;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Goods received for a purchase order; `items` only on its own page.
 *
 * @mixin GoodsReceiving
 */
class GoodsReceivingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_number' => $this->document_number,
            'purchase_order' => $this->purchaseOrder?->only(['id', 'document_number', 'status']),
            'supplier' => $this->supplier?->only(['id', 'name']),
            'notes' => $this->notes,
            'received_by' => $this->receiver?->only(['id', 'name']),
            'received_at' => $this->received_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'purchase_order_item_id' => $item->purchase_order_item_id,
                'product' => $item->product?->only(['id', 'title', 'sku']),
                'qty_received' => $item->qty_received,
                'unit_price' => $item->purchaseOrderItem?->unit_price,
                'batch_number' => $item->batch_number,
                'expiry_date' => $item->expiry_date?->toDateString(),
                'notes' => $item->notes,
            ])),
        ];
    }
}
