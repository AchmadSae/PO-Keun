<?php

namespace App\Domain\Retail\Catalog\Http\Controllers\Api\V1;

use App\Domain\Retail\Catalog\Models\ProductAttribute;
use App\Domain\Retail\Catalog\Services\ProductAttributeService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;

class ProductAttributeController extends Controller
{
    /** Daftar atribut varian */
    public function index(Request $request): AnonymousResourceCollection
    {
        return Pagination::collection(ProductAttribute::query()->select(['id', 'name'])->orderBy('name'), $request, JsonResource::class);
    }

    /** Tambah atribut varian */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:retail_product_attributes,name'],
        ]);

        return response()->json(['data' => ProductAttribute::create($validated)->only(['id', 'name'])], 201);
    }

    /** Hapus atribut varian */
    public function destroy(ProductAttribute $productAttribute, ProductAttributeService $attributes): Response
    {
        $attributes->delete($productAttribute);

        return response()->noContent();
    }
}
