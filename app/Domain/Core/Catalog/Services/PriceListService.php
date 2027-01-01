<?php

namespace App\Domain\Core\Catalog\Services;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Shared\Catalog\VariantLookup;
use Illuminate\Support\Collection;

/** Selling prices per outlet of products and, when a product has them, of its variants (P5-02). */
class PriceListService
{
    public function __construct(private readonly VariantLookup $variantLookup) {}

    /**
     * The price list row of each product. A product with variants has no price of its own (P5-01).
     *
     * @param  Collection<int, Product>  $products
     * @param  array<int, int>  $outletIds
     */
    public function rows(Collection $products, array $outletIds): Collection
    {
        $withVariants = $this->variantLookup->productIdsWithVariants($products->pluck('id')->all());
        $overrides = ProductOutletSetting::whereIn('product_id', $products->pluck('id'))->whereIn('outlet_id', $outletIds)
            ->whereNotNull('sell_price')->get()->groupBy('product_id');

        return $products->map(function (Product $product) use ($outletIds, $withVariants, $overrides) {
            $hasVariants = in_array($product->id, $withVariants, true);
            $own = $overrides->get($product->id)?->pluck('sell_price', 'outlet_id') ?? collect();

            return [
                'product_id' => $product->id,
                'title' => $product->title,
                'sku' => $product->sku,
                'category' => $product->category?->only(['id', 'name']),
                'sell_price' => $product->sell_price,
                'prices' => $hasVariants ? [] : $this->prices(collect($outletIds)->mapWithKeys(fn (int $id) => [$id => $own[$id] ?? $product->sell_price])),
                'variants' => $hasVariants ? collect($this->variantLookup->priceListRows($product->id, $outletIds))->map(fn (array $variant) => [
                    'product_variant_id' => $variant['product_variant_id'],
                    'label' => $variant['label'],
                    'sku' => $variant['sku'],
                    'prices' => $this->prices(collect($variant['prices'])),
                ])->all() : [],
            ];
        });
    }

    /** @param 'product'|'variant' $kind */
    public function setPrice(string $kind, int $id, int $outletId, int $sellPrice): void
    {
        if ($kind === 'variant') {
            $this->variantLookup->updatePrice($id, $outletId, $sellPrice);

            return;
        }

        ProductOutletSetting::updateOrCreate(
            ['product_id' => Product::findOrFail($id)->id, 'outlet_id' => $outletId],
            ['sell_price' => $sellPrice]
        );
    }

    private function prices(Collection $byOutlet): array
    {
        return $byOutlet->map(fn (int $price, int $outletId) => ['outlet_id' => $outletId, 'sell_price' => $price])->values()->all();
    }
}
