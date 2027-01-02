<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Catalog\UnitLookup;
use App\Domain\Shared\Catalog\VariantLookup;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Domain\Shared\Sales\LineExtras;
use App\Domain\Shared\Sales\OrderContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What the cashier can sell at the current outlet (moved from TransactionController, P7-06.3). */
class PosCatalogService
{
    public function __construct(
        private readonly CartPricingService $cartPricing,
        private readonly CurrentOutlet $currentOutlet,
        private readonly CapabilityChecker $capabilities,
        private readonly VariantLookup $variantLookup,
        private readonly UnitLookup $unitLookup,
        private readonly LineExtras $lineExtras,
        private readonly OrderContext $orderContext
    ) {}

    public function product(int $productId): ?Product
    {
        return Product::find($productId);
    }

    public function categories(): Collection
    {
        return Category::select('id', 'name', 'image')->orderBy('name')->get();
    }

    /** Product grid of the POS page: in stock, without products that are sold per variant. */
    public function grid(): Collection
    {
        // ADR-0004: the grid shows stock and price of the outlet the cashier works in.
        $outletId = $this->currentOutlet->id();
        $products = Product::with('category:id,name')
            ->select('id', 'barcode', 'title', 'description', 'image', 'buy_price', 'sell_price', 'stock', 'category_id')
            ->inStockAt($outletId)
            ->when($outletId !== null, fn ($query) => $query->withOutletFigures($outletId))
            ->orderBy('title')
            ->get();

        // P5-01: a product with variants is not directly sellable (the grid tile has no variant
        // picker yet); it is reachable only through barcode/SKU search, which resolves the variant.
        $variantProductIds = $this->variantLookup->productIdsWithVariants($products->pluck('id')->all());
        $products = $products->reject(fn (Product $product) => in_array($product->id, $variantProductIds, true))->values();
        $extras = $this->extras($products);

        return $products->map(fn (Product $product) => [...$product->toArray(), ...$extras[$product->id]]);
    }

    /** Products offered at the current outlet, filtered by name, barcode or SKU. Pass a page of it to extras(). */
    public function search(?string $search, ?int $categoryId, bool $inStock): Builder
    {
        $outletId = $this->currentOutlet->id();

        return Product::query()
            ->with('category:id,name')
            ->availableAt($outletId)
            ->when($inStock, fn (Builder $query) => $query->inStockAt($outletId))
            ->when($outletId !== null, fn (Builder $query) => $query->withOutletFigures($outletId))
            ->when(filled($search), fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('title', '%'.$search.'%')
                ->orWhereLike('barcode', '%'.$search.'%')
                ->orWhereLike('sku', '%'.$search.'%')))
            ->when($categoryId, fn (Builder $query) => $query->where('category_id', $categoryId))
            ->orderBy('title')
            ->orderBy('id');
    }

    /**
     * Applies the outlet's stock and price to $products, and returns per product id the selling
     * units and the promo badge.
     *
     * @param  Collection<int, Product>  $products
     * @return array<int, array{units: array, pricing_badge: ?array}>
     */
    public function extras(Collection $products): array
    {
        $outletId = $this->currentOutlet->id();
        $products->each(fn (Product $product) => $this->applyOutletFigures($product, $outletId));

        // P5-02: a product with alternate selling units (e.g. "Dus") carries them so the grid can
        // offer a unit picker; without the capability (or for a product with none) this is empty.
        $units = $this->capabilities->allows('retail.uom.manage')
            ? $this->unitLookup->unitsForProducts($products->pluck('id')->all())
            : [];
        $badges = $this->cartPricing->productBadges($products);

        return $products->mapWithKeys(function (Product $product) use ($units, $badges) {
            $pricing = $badges->get($product->id);

            return [$product->id => [
                'units' => $units[$product->id] ?? [],
                'pricing_badge' => $pricing && ! empty($pricing['pricing_rule']) ? [
                    'label' => $pricing['pricing_rule']['label'],
                    'promo_price' => $pricing['pricing_rule']['price_context']
                        ? $pricing['effective_unit_price']
                        : null,
                    'base_price' => $pricing['base_unit_price'],
                    'kind' => $pricing['pricing_rule']['kind'],
                ] : null,
            ]];
        })->all();
    }

    /** Modifier groups per product id (P7-07.2); empty for an outlet that does not use them. */
    public function modifierGroups(array $productIds): array
    {
        return $this->lineExtras->choices($productIds);
    }

    /** Tables the cashier can put an order on (P7-07.2). */
    public function tables(): array
    {
        return $this->orderContext->tables();
    }

    /** Ids among $productIds that are sold per variant, so only through the variant's own code. */
    public function soldPerVariant(array $productIds): array
    {
        return $this->variantLookup->productIdsWithVariants($productIds);
    }

    /** What a scanned code sells: a Product, a variant match, a unit match, or null. */
    public function findByCode(string $code): Product|array|null
    {
        $outletId = $this->currentOutlet->id();

        // P5-01: SKU and variant lookup is a retail capability; without it this is a plain
        // barcode-only match against a simple product.
        $skuAndVariantAllowed = $this->capabilities->allows('retail.barcode.scan');

        $product = Product::where('barcode', $code)
            ->when($skuAndVariantAllowed, fn (Builder $query) => $query->orWhere('sku', $code))
            ->first();

        if ($product && $this->variantLookup->productIdsWithVariants([$product->id]) === []) {
            $this->applyOutletFigures($product, $outletId);

            return $product;
        }

        if (! $skuAndVariantAllowed) {
            return null;
        }

        if ($variantMatch = $this->variantLookup->findByCode($code, $outletId)) {
            return $variantMatch;
        }

        // P5-02: a code can also be an alternate unit's own barcode (e.g. a "Dus" label).
        $unitMatch = $this->unitLookup->findByCode($code);
        $unitProduct = $unitMatch ? Product::find($unitMatch['product_id']) : null;

        if (! $unitProduct) {
            return null;
        }

        $this->applyOutletFigures($unitProduct, $outletId);

        return [
            'product_id' => $unitProduct->id,
            'product_unit_id' => $unitMatch['product_unit_id'],
            'title' => $unitProduct->title,
            'unit_label' => $unitMatch['name'],
            'sell_price' => $unitMatch['sell_price'],
            'stock' => intdiv($unitProduct->stock, max(1, $unitMatch['conversion_factor'])),
        ];
    }

    /** Show the product with the stock and price of $outletId (ADR-0004). */
    private function applyOutletFigures(Product $product, ?int $outletId): void
    {
        if ($outletId === null) {
            return;
        }

        $hasFigures = array_key_exists('outlet_stock', $product->getAttributes());
        $stock = $hasFigures ? (int) $product->outlet_stock : $product->stockAt($outletId);
        $price = $hasFigures ? ($product->outlet_sell_price ?? $product->sell_price) : $product->priceAt($outletId);

        $product->setAttribute('stock', $stock);
        $product->setAttribute('sell_price', (int) $price);
        $product->offsetUnset('outlet_stock');
        $product->offsetUnset('outlet_sell_price');
    }
}
