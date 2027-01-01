<?php

namespace App\Domain\Core\Catalog\Http\Controllers\Api\V1;

use App\Domain\Core\Catalog\Http\Requests\ProductRequest;
use App\Domain\Core\Catalog\Http\Requests\StoreProductRequest;
use App\Domain\Core\Catalog\Http\Resources\ProductResource;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Services\ProductService;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $products,
        private readonly CurrentOutlet $currentOutlet
    ) {}

    /** Daftar produk */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
        ]);

        return Pagination::collection(
            Product::query()->with($this->relations())->search($filters['search'] ?? null)
                ->when($filters['category_id'] ?? null, fn ($query, $categoryId) => $query->where('category_id', $categoryId))
                ->orderByDesc('id'),
            $request,
            ProductResource::class
        );
    }

    /** Detail produk */
    public function show(Product $product): ProductResource
    {
        return $this->resource($product);
    }

    /** Tambah produk */
    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = $this->products->create($request->validated(), $request->file('image'), $request->user()->id);

        return $this->resource($product)->response()->setStatusCode(201);
    }

    /** Ubah produk */
    public function update(ProductRequest $request, Product $product): ProductResource
    {
        $this->products->update($product, $request->validated(), $request->file('image'));

        return $this->resource($product);
    }

    /** Hapus produk */
    public function destroy(Product $product): Response
    {
        $this->products->delete($product);

        return response()->noContent();
    }

    private function resource(Product $product): ProductResource
    {
        return new ProductResource($product->load($this->relations()));
    }

    private function relations(): array
    {
        return ['category:id,name', 'outletSettings' => fn ($query) => $query->where('outlet_id', $this->currentOutlet->idOrDefault())];
    }
}
