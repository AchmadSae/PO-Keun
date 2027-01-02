<?php

namespace App\Domain\Core\Inventory\Services;

use App\Domain\Core\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Builder;

/** Products to put in a stock document, with their stock at the outlet as `outlet_stock`. */
class InventoryProductSearch
{
    public function query(?int $outletId, ?string $term): Builder
    {
        return Product::query()
            ->with('category:id,name')
            ->search($term)
            ->withOutletFigures($outletId)
            ->orderBy('title')
            ->orderBy('id');
    }

    /** A row of the /api/v1 list; the product comes from query(). */
    public function present(Product $product): array
    {
        return [
            ...$product->only(['id', 'title', 'sku', 'barcode']),
            'category' => $product->category?->only(['id', 'name']),
            'stock' => (int) $product->outlet_stock,
            'requires_batch_tracking' => (bool) $product->requires_batch_tracking,
        ];
    }
}
