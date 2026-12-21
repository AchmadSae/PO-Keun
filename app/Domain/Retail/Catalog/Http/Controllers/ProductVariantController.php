<?php

namespace App\Domain\Retail\Catalog\Http\Controllers;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Domain\Retail\Catalog\Services\ProductVariantService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Variant CRUD for one product (P5-01); invariants live in ProductVariantService. */
class ProductVariantController extends Controller
{
    public function __construct(
        private readonly ProductVariantService $productVariantService
    ) {}

    public function index(Product $product): JsonResponse
    {
        $variants = ProductVariant::where('product_id', $product->id)
            ->with('values.attribute')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $variants]);
    }

    public function store(Request $request, Product $product): JsonResponse
    {
        $validated = $this->validated($request);

        $variant = $this->productVariantService->create($product, $validated, $request->user()?->id);

        return response()->json(['data' => $variant], 201);
    }

    public function update(Request $request, Product $product, ProductVariant $productVariant): JsonResponse
    {
        abort_if($productVariant->product_id !== $product->id, 404);

        $validated = $this->validated($request, $productVariant->id);

        $variant = $this->productVariantService->update($productVariant, $validated, $request->user()?->id);

        return response()->json(['data' => $variant]);
    }

    public function destroy(Product $product, ProductVariant $productVariant): JsonResponse
    {
        abort_if($productVariant->product_id !== $product->id, 404);

        $this->productVariantService->delete($productVariant);

        return response()->json(['success' => true]);
    }

    private function validated(Request $request, ?int $excludeVariantId = null): array
    {
        return $request->validate([
            'sku' => ['nullable', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:255'],
            'buy_price' => ['required', 'integer', 'min:0'],
            'sell_price' => ['required', 'integer', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'attributes' => ['required', 'array', 'min:1'],
            'attributes.*.product_attribute_id' => ['required', 'integer', 'exists:retail_product_attributes,id'],
            'attributes.*.value' => ['required', 'string', 'max:255'],
        ]);
    }
}
