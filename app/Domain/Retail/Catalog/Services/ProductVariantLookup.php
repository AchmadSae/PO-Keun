<?php

namespace App\Domain\Retail\Catalog\Services;

use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Domain\Shared\Catalog\VariantLookup;

/**
 * Concrete Retail side of the Shared\Catalog\VariantLookup contract (P5-01), bound in
 * AppServiceProvider so Core can resolve it without importing Retail (same pattern as
 * Shared\Outlet\CurrentOutlet / Core\Outlet\OutletContext).
 */
class ProductVariantLookup implements VariantLookup
{
    public function __construct(
        private readonly VariantStockService $variantStockService
    ) {}

    public function productIdsWithVariants(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return ProductVariant::query()
            ->whereIn('product_id', $productIds)
            ->distinct()
            ->pluck('product_id')
            ->all();
    }

    public function findByCode(string $code, ?int $outletId): ?array
    {
        $variant = ProductVariant::active()
            ->where(fn ($query) => $query->where('sku', $code)->orWhere('barcode', $code))
            ->with(['product.category', 'values.attribute'])
            ->first();

        if (! $variant || ! $variant->isAvailableAt($outletId)) {
            return null;
        }

        return $this->toArray($variant, $outletId);
    }

    public function get(int $productVariantId, ?int $outletId): ?array
    {
        $variant = ProductVariant::active()
            ->with(['product.category', 'values.attribute'])
            ->find($productVariantId);

        if (! $variant || ! $variant->isAvailableAt($outletId)) {
            return null;
        }

        return $this->toArray($variant, $outletId);
    }

    public function deductForSale(
        int $productVariantId,
        int $transactionId,
        ?int $outletId,
        int $qty,
        ?string $invoice = null,
        ?int $userId = null
    ): void {
        $variant = ProductVariant::findOrFail($productVariantId);

        $this->variantStockService->recordSale($variant, $transactionId, $outletId, $qty, $invoice, $userId);
    }

    public function priceListRows(int $productId, array $outletIds): array
    {
        return ProductVariant::query()
            ->where('product_id', $productId)
            ->with('values')
            ->get()
            ->map(function (ProductVariant $variant) use ($outletIds) {
                $prices = [];
                foreach ($outletIds as $outletId) {
                    $prices[$outletId] = $variant->priceAt($outletId);
                }

                return [
                    'product_variant_id' => $variant->id,
                    'label' => $variant->label(),
                    'sku' => $variant->sku,
                    'prices' => $prices,
                ];
            })
            ->all();
    }

    public function updatePrice(int $productVariantId, int $outletId, int $sellPrice): void
    {
        $variant = ProductVariant::findOrFail($productVariantId);

        $variant->outletSettings()->updateOrCreate(
            ['outlet_id' => $outletId],
            ['sell_price' => $sellPrice]
        );
    }

    private function toArray(ProductVariant $variant, ?int $outletId): array
    {
        $product = $variant->product;

        return [
            'product_id' => $variant->product_id,
            'product_variant_id' => $variant->id,
            'sku' => $variant->sku,
            'barcode' => $variant->barcode,
            'title' => $product?->title,
            'variant_label' => $variant->label(),
            'description' => $product?->description,
            'image' => $product?->image,
            'category_id' => $product?->category_id,
            'buy_price' => (int) $variant->buy_price,
            'sell_price' => $variant->priceAt($outletId),
            'stock' => $variant->stockAt($outletId),
        ];
    }
}
