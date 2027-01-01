<?php

namespace App\Domain\Core\Purchasing\Http\Resources;

use App\Domain\Core\Purchasing\Models\SupplierReturn;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Goods going back to a supplier; `items` only on its own page.
 *
 * @mixin SupplierReturn
 */
class SupplierReturnResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_number' => $this->document_number,
            'status' => $this->status,
            'supplier' => $this->supplier?->only(['id', 'name']),
            'goods_receiving_id' => $this->goods_receiving_id,
            'payable_id' => $this->payable_id,
            'notes' => $this->notes,
            'items_count' => $this->whenCounted('items'),
            'created_by' => $this->creator?->only(['id', 'name']),
            'created_at' => $this->created_at,
            'returned_at' => $this->returned_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'product' => $item->product?->only(['id', 'title', 'sku']),
                'qty_returned' => $item->qty_returned,
                'unit_price' => $item->unit_price,
                'reason' => $item->reason,
                'notes' => $item->notes,
            ])),
        ];
    }
}
