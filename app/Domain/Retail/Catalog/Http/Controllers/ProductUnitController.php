<?php

namespace App\Domain\Retail\Catalog\Http\Controllers;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Retail\Catalog\Models\ProductUnit;
use App\Domain\Retail\Catalog\Services\ProductUnitService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    public function store(Request $request, Product $product): JsonResponse
    {
        $validated = $this->validated($request);

        $unit = $this->productUnitService->create($product, $validated);

        return response()->json(['data' => $unit], 201);
    }

    public function update(Request $request, Product $product, ProductUnit $productUnit): JsonResponse
    {
        abort_if($productUnit->product_id !== $product->id, 404);

        $validated = $this->validated($request);

        $unit = $this->productUnitService->update($productUnit, $validated);

        return response()->json(['data' => $unit]);
    }

    public function destroy(Product $product, ProductUnit $productUnit): JsonResponse
    {
        abort_if($productUnit->product_id !== $product->id, 404);

        $this->productUnitService->delete($productUnit);

        return response()->json(['success' => true]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'conversion_factor' => ['required', 'integer', 'min:1'],
            'sell_price' => ['required', 'integer', 'min:0'],
            'barcode' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
