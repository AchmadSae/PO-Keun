<?php

namespace App\Domain\Core\Inventory\Http\Controllers\Api\V1;

use App\Domain\Core\Inventory\Services\InventoryProductSearch;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InventoryProductController extends Controller
{
    /** Cari produk untuk dokumen stok, dengan stok di outlet aktif */
    public function index(Request $request, InventoryProductSearch $products, CurrentOutlet $currentOutlet): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return Pagination::rows(
            $products->query($currentOutlet->idOrDefault(), $filters['search'] ?? null),
            $request,
            fn ($product) => $products->present($product)
        );
    }
}
