<?php

namespace App\Domain\Core\Inventory\Http\Controllers\Api\V1;

use App\Domain\Core\Inventory\Services\InventoryProductSearch;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryProductController extends Controller
{
    /** Cari produk untuk dokumen stok, dengan stok di outlet aktif */
    public function index(Request $request, InventoryProductSearch $products, CurrentOutlet $currentOutlet): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return JsonResource::collection(
            Pagination::paginate($products->query($currentOutlet->idOrDefault(), $filters['search'] ?? null), $request)
                ->through(fn ($product) => [
                    ...$product->only(['id', 'title', 'sku', 'barcode']),
                    'category' => $product->category?->only(['id', 'name']),
                    'stock' => (int) $product->outlet_stock,
                    'requires_batch_tracking' => (bool) $product->requires_batch_tracking,
                ])
        );
    }
}
