<?php

namespace App\Domain\Core\Catalog\Http\Resources;

use App\Domain\Core\Catalog\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A product to manage. Needs `category` and the `outletSettings` of the current outlet loaded.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $here = $this->outletSettings->first();

        return [
            'id' => $this->id,
            'barcode' => $this->barcode,
            'sku' => $this->sku,
            'title' => $this->title,
            'description' => $this->description,
            'image' => $this->image,
            'category' => $this->category?->only(['id', 'name']),
            'buy_price' => $this->buy_price,
            // The base price; outlet_sell_price is what the current outlet charges.
            'sell_price' => $this->sell_price,
            'outlet_sell_price' => $here?->sell_price ?? $this->sell_price,
            // At the current outlet; total_stock counts every outlet.
            'stock' => $here?->stock ?? 0,
            'total_stock' => $this->stock,
            'requires_batch_tracking' => (bool) $this->requires_batch_tracking,
        ];
    }
}
