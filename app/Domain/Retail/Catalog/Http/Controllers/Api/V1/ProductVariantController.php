<?php

namespace App\Domain\Retail\Catalog\Http\Controllers\Api\V1;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Retail\Catalog\Http\Requests\ProductVariantRequest;
use App\Domain\Retail\Catalog\Http\Resources\ProductVariantResource;
use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Domain\Retail\Catalog\Services\ProductVariantService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProductVariantController extends Controller
{
    public function __construct(private readonly ProductVariantService $variants) {}

    /** Daftar varian produk */
    public function index(Request $request, Product $product): AnonymousResourceCollection
    {
        return Pagination::collection(
            ProductVariant::query()->where('product_id', $product->id)->with(['values.attribute', 'outletSettings'])->orderBy('id'),
            $request,
            ProductVariantResource::class
        );
    }

    /** Tambah varian produk */
    public function store(ProductVariantRequest $request, Product $product): JsonResponse
    {
        $variant = $this->variants->create($product, $request->validated(), $request->user()->id);

        return (new ProductVariantResource($variant))->response()->setStatusCode(201);
    }

    /** Ubah varian produk */
    public function update(ProductVariantRequest $request, Product $product, ProductVariant $productVariant): ProductVariantResource
    {
        abort_if($productVariant->product_id !== $product->id, 404);

        return new ProductVariantResource($this->variants->update($productVariant, $request->validated(), $request->user()->id));
    }

    /** Hapus varian produk */
    public function destroy(Product $product, ProductVariant $productVariant): Response
    {
        abort_if($productVariant->product_id !== $product->id, 404);

        $this->variants->delete($productVariant);

        return response()->noContent();
    }
}
