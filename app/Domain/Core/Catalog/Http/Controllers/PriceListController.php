<?php

namespace App\Domain\Core\Catalog\Http\Controllers;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Shared\Catalog\VariantLookup;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A per-outlet price list for every product (and, when it has variants, every variant) across
 * every active outlet (P5-02, ADR-0004). The underlying override (ProductOutletSetting.sell_price,
 * or its Retail variant equivalent via VariantLookup) already existed from P3-02/P5-01; this page
 * is the first UI to see and change it across outlets at once rather than one product at a time.
 */
class PriceListController extends Controller
{
    public function __construct(
        private readonly VariantLookup $variantLookup
    ) {}

    public function index()
    {
        $outlets = Outlet::active()->orderBy('name')->get(['id', 'name']);
        $outletIds = $outlets->pluck('id')->all();

        $products = Product::with('category:id,name')
            ->select('id', 'title', 'sku', 'barcode', 'sell_price', 'category_id')
            ->orderBy('title')
            ->get();

        $variantProductIds = $this->variantLookup->productIdsWithVariants($products->pluck('id')->all());

        $rows = $products->flatMap(function (Product $product) use ($outletIds, $variantProductIds) {
            if (in_array($product->id, $variantProductIds, true)) {
                // P5-01: a product with variants is not directly sellable; its own price is not
                // part of the list — each variant gets its own row instead.
                return collect($this->variantLookup->priceListRows($product->id, $outletIds))
                    ->map(fn (array $variant) => [
                        'kind' => 'variant',
                        'id' => $variant['product_variant_id'],
                        'product_id' => $product->id,
                        'title' => $product->title.' — '.$variant['label'],
                        'sku' => $variant['sku'],
                        'category' => $product->category?->name,
                        'prices' => $variant['prices'],
                    ]);
            }

            $prices = [];
            foreach ($outletIds as $outletId) {
                $prices[$outletId] = $product->priceAt($outletId);
            }

            return collect([[
                'kind' => 'product',
                'id' => $product->id,
                'product_id' => $product->id,
                'title' => $product->title,
                'sku' => $product->sku,
                'category' => $product->category?->name,
                'prices' => $prices,
            ]]);
        })->values();

        return Inertia::render('Dashboard/PriceLists/Index', [
            'outlets' => $outlets,
            'rows' => $rows,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kind' => ['required', 'in:product,variant'],
            'id' => ['required', 'integer'],
            'outlet_id' => ['required', 'integer', 'exists:outlets,id'],
            'sell_price' => ['required', 'integer', 'min:0'],
        ]);

        if ($validated['kind'] === 'variant') {
            $this->variantLookup->updatePrice($validated['id'], $validated['outlet_id'], $validated['sell_price']);
        } else {
            $product = Product::findOrFail($validated['id']);

            ProductOutletSetting::updateOrCreate(
                ['product_id' => $product->id, 'outlet_id' => $validated['outlet_id']],
                ['sell_price' => $validated['sell_price']]
            );
        }

        return back()->with('success', 'Harga diperbarui.');
    }
}
