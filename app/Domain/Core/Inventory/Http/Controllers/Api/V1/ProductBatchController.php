<?php

namespace App\Domain\Core\Inventory\Http\Controllers\Api\V1;

use App\Domain\Core\Inventory\Http\Resources\ProductBatchResource;
use App\Domain\Core\Inventory\Models\GoodsReceivingItem;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductBatchController extends Controller
{
    /** Batch dan tanggal kedaluwarsa barang yang diterima */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'product_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:expired,expiring_soon'],
        ]);

        return Pagination::collection(
            GoodsReceivingItem::query()->batches($request->integer('product_id') ?: null, $filters['status'] ?? null),
            $request,
            ProductBatchResource::class
        );
    }
}
