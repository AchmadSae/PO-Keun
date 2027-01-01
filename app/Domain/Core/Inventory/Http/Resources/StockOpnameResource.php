<?php

namespace App\Domain\Core\Inventory\Http\Resources;

use App\Domain\Core\Inventory\Models\StockOpname;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A stock count; `items` only on its own page.
 *
 * @mixin StockOpname
 */
class StockOpnameResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status,
            'notes' => $this->notes,
            'items_count' => $this->whenCounted('items'),
            'created_by' => $this->creator?->only(['id', 'name']),
            'created_at' => $this->created_at,
            'finalized_by' => $this->finalizer?->only(['id', 'name']),
            'finalized_at' => $this->finalized_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'product' => $item->product?->only(['id', 'title', 'sku', 'barcode']),
                'system_stock' => $item->system_stock,
                'physical_stock' => $item->physical_stock,
                'difference' => $item->difference,
                'adjustment_reason' => $item->adjustment_reason,
            ])),
        ];
    }
}
