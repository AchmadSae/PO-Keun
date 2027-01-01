<?php

namespace App\Domain\Retail\Catalog\Http\Controllers;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Retail\Catalog\Http\Requests\ProductVariantRequest;
use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Domain\Retail\Catalog\Services\ProductVariantService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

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

    public function store(ProductVariantRequest $request, Product $product): JsonResponse
    {
        $variant = $this->productVariantService->create($product, $request->validated(), $request->user()?->id);

        return response()->json(['data' => $variant], 201);
    }

    public function update(ProductVariantRequest $request, Product $product, ProductVariant $productVariant): JsonResponse
    {
        abort_if($productVariant->product_id !== $product->id, 404);

        $variant = $this->productVariantService->update($productVariant, $request->validated(), $request->user()?->id);

        return response()->json(['data' => $variant]);
    }

    public function destroy(Product $product, ProductVariant $productVariant): JsonResponse
    {
        abort_if($productVariant->product_id !== $product->id, 404);

        $this->productVariantService->delete($productVariant);

        return response()->json(['success' => true]);
    }
}
