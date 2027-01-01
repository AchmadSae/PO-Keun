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
}
