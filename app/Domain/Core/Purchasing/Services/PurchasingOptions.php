<?php

namespace App\Domain\Core\Purchasing\Services;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Purchasing\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;

/** What the purchasing forms choose from, also for a user who cannot manage products or suppliers. */
class PurchasingOptions
{
    public function products(?string $term = null): Builder
    {
        return Product::query()->select(['id', 'title', 'sku', 'buy_price', 'stock'])->search($term)->orderBy('title')->orderBy('id');
    }

    public function suppliers(?string $term = null): Builder
    {
        return Supplier::query()->select(['id', 'name'])
            ->when($term, fn ($query) => $query->where('name', 'ilike', "%{$term}%"))
            ->orderBy('name')->orderBy('id');
    }
}
