<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Fnb\Models\TableSession;

/**
 * Builds the public QR menu for a table session (P4-01): products available at the
 * table's outlet, with that outlet's price and stock, grouped by category. A product
 * with no stock at the outlet still shows, marked out of stock ("habis").
 */
class QrMenuService
{
    /** @return array<int, array{id: ?int, name: string, products: array}> */
    public function forSession(TableSession $session): array
    {
        $outletId = $session->table->outlet_id;

        $products = Product::query()
            ->select('id', 'title', 'description', 'image', 'sell_price', 'category_id')
            ->with('category:id,name')
            ->availableAt($outletId)
            ->withOutletFigures($outletId)
            ->orderBy('title')
            ->get();

        return $products
            ->groupBy('category_id')
            ->map(fn ($items) => [
                'id' => $items->first()->category?->id,
                'name' => $items->first()->category?->name ?? 'Lainnya',
                'products' => $items->map(fn (Product $product) => $this->present($product))->values()->all(),
            ])
            ->sortBy('name')
            ->values()
            ->all();
    }

    private function present(Product $product): array
    {
        $stock = (int) ($product->outlet_stock ?? 0);

        return [
            'id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'image' => $product->image,
            'price' => (int) ($product->outlet_sell_price ?? $product->sell_price),
            'stock' => $stock,
            'out_of_stock' => $stock <= 0,
        ];
    }
}
