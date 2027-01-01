<?php

namespace App\Domain\Retail\Catalog\Http\Controllers;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Retail\Catalog\Http\Requests\ProductUnitRequest;
use App\Domain\Retail\Catalog\Models\ProductUnit;
use App\Domain\Retail\Catalog\Services\ProductUnitService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** Unit CRUD for one product (P5-02); invariants live in ProductUnitService. */
class ProductUnitController extends Controller
{
    public function __construct(
        private readonly ProductUnitService $productUnitService
    ) {}

    public function index(Product $product): JsonResponse
    {
        $units = ProductUnit::where('product_id', $product->id)
            ->orderBy('conversion_factor')
            ->get();

        return response()->json(['data' => $units]);
    }

    public function store(ProductUnitRequest $request, Product $product): JsonResponse
    {
        $unit = $this->productUnitService->create($product, $request->validated());

        return response()->json(['data' => $unit], 201);
    }

    public function update(ProductUnitRequest $request, Product $product, ProductUnit $productUnit): JsonResponse
    {
        abort_if($productUnit->product_id !== $product->id, 404);

        $unit = $this->productUnitService->update($productUnit, $request->validated());

        return response()->json(['data' => $unit]);
    }

    public function destroy(Product $product, ProductUnit $productUnit): JsonResponse
    {
        abort_if($productUnit->product_id !== $product->id, 404);

        $this->productUnitService->delete($productUnit);

        return response()->json(['success' => true]);
    }
}
