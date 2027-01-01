<?php

namespace App\Domain\Retail\Catalog\Http\Controllers\Api\V1;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Retail\Catalog\Http\Requests\ProductUnitRequest;
use App\Domain\Retail\Catalog\Http\Resources\ProductUnitResource;
use App\Domain\Retail\Catalog\Models\ProductUnit;
use App\Domain\Retail\Catalog\Services\ProductUnitService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProductUnitController extends Controller
{
    public function __construct(private readonly ProductUnitService $units) {}

    /** Daftar satuan jual produk */
    public function index(Request $request, Product $product): AnonymousResourceCollection
    {
        return Pagination::collection(ProductUnit::query()->where('product_id', $product->id)->orderBy('conversion_factor')->orderBy('id'), $request, ProductUnitResource::class);
    }

    /** Tambah satuan jual */
    public function store(ProductUnitRequest $request, Product $product): JsonResponse
    {
        return (new ProductUnitResource($this->units->create($product, $request->validated())))->response()->setStatusCode(201);
    }

    /** Ubah satuan jual */
    public function update(ProductUnitRequest $request, Product $product, ProductUnit $productUnit): ProductUnitResource
    {
        abort_if($productUnit->product_id !== $product->id, 404);

        return new ProductUnitResource($this->units->update($productUnit, $request->validated()));
    }

    /** Hapus satuan jual */
    public function destroy(Product $product, ProductUnit $productUnit): Response
    {
        abort_if($productUnit->product_id !== $product->id, 404);

        $this->units->delete($productUnit);

        return response()->noContent();
    }
}
