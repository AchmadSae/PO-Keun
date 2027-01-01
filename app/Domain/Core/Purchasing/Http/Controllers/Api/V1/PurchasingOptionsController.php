<?php

namespace App\Domain\Core\Purchasing\Http\Controllers\Api\V1;

use App\Domain\Core\Purchasing\Services\PurchasingOptions;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchasingOptionsController extends Controller
{
    public function __construct(private readonly PurchasingOptions $options) {}

    /** Pilihan supplier untuk form dan filter pembelian */
    public function suppliers(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return Pagination::collection($this->options->suppliers($filters['search'] ?? null), $request, JsonResource::class);
    }

    /** Pilihan produk untuk PO dan retur supplier */
    public function products(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return JsonResource::collection(
            Pagination::paginate($this->options->products($filters['search'] ?? null), $request)
                ->through(fn ($product) => [...$product->only(['id', 'title', 'sku', 'buy_price']), 'total_stock' => $product->stock])
        );
    }
}
