<?php

namespace App\Domain\Retail\Catalog\Services;

use App\Domain\Retail\Catalog\Models\ProductUnit;
use App\Domain\Shared\Catalog\UnitLookup;

/**
 * Concrete Retail side of the Shared\Catalog\UnitLookup contract (P5-02), bound in
 * AppServiceProvider so Core can resolve it without importing Retail.
 */
class ProductUnitLookup implements UnitLookup
{
    public function unitsForProduct(int $productId): array
    {
        return ProductUnit::query()
            ->where('product_id', $productId)
            ->orderBy('conversion_factor')
            ->get()
            ->map(fn (ProductUnit $unit) => $this->toArray($unit))
            ->all();
    }

    public function unitsForProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return ProductUnit::query()
            ->whereIn('product_id', $productIds)
            ->orderBy('conversion_factor')
            ->get()
            ->map(fn (ProductUnit $unit) => $this->toArray($unit))
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->values()->all())
            ->all();
    }

    public function get(int $productUnitId): ?array
    {
        $unit = ProductUnit::find($productUnitId);

        return $unit ? $this->toArray($unit) : null;
    }

    public function findByCode(string $code): ?array
    {
        $unit = ProductUnit::where('barcode', $code)->first();

        return $unit ? $this->toArray($unit) : null;
    }

    private function toArray(ProductUnit $unit): array
    {
        return [
            'product_id' => $unit->product_id,
            'product_unit_id' => $unit->id,
            'name' => $unit->name,
            'conversion_factor' => (int) $unit->conversion_factor,
            'sell_price' => (int) $unit->sell_price,
            'barcode' => $unit->barcode,
        ];
    }
}
