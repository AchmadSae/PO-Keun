<?php

namespace App\Domain\Core\Purchasing\Http\Resources;

use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A purchase order of the whole store, not of one outlet; `items` only on its own page.
 *
 * @mixin PurchaseOrder
 */
class PurchaseOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_number' => $this->document_number,
            'status' => $this->status,
            'supplier' => $this->supplier?->only(['id', 'name']),
            'notes' => $this->notes,
            'items_count' => $this->whenCounted('items'),
            'created_by' => $this->creator?->only(['id', 'name']),
            'created_at' => $this->created_at,
            'ordered_at' => $this->ordered_at,
            'completed_at' => $this->completed_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'product' => $item->product?->only(['id', 'title', 'sku']),
                'requires_batch_tracking' => (bool) $item->product?->requires_batch_tracking,
                'qty_ordered' => $item->qty_ordered,
                'qty_received' => $item->qty_received,
                /** @var int */
                'qty_outstanding' => max(0, $item->qty_ordered - $item->qty_received),
                'unit_price' => $item->unit_price,
            ])),
            'payable' => $this->whenLoaded('payable', fn () => $this->payable ? new PayableResource($this->payable) : null),
        ];
    }
}
