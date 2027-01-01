<?php

namespace App\Domain\Core\Inventory\Http\Resources;

use App\Domain\Core\Inventory\Models\StockMutation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One line of the stock history of the current outlet.
 *
 * @mixin StockMutation
 */
class StockMutationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product' => $this->product?->only(['id', 'title', 'sku', 'barcode']),
            'mutation_type' => $this->mutation_type,
            'qty' => $this->qty,
            'stock_before' => $this->stock_before,
            'stock_after' => $this->stock_after,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'notes' => $this->notes,
            'created_by' => $this->creator?->only(['id', 'name']),
            'created_at' => $this->created_at,
        ];
    }
}
