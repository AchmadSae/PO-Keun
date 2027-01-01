<?php

namespace App\Domain\Core\Inventory\Http\Controllers\Api\V1;

use App\Domain\Core\Inventory\Http\Resources\StockMutationResource;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockMutationController extends Controller
{
    /** Riwayat mutasi stok outlet aktif */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'product_id' => ['nullable', 'integer'],
            'mutation_type' => ['nullable', 'in:in,out,adjustment'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        return Pagination::collection(
            StockMutation::query()->with(['product:id,title,sku,barcode', 'creator:id,name'])->filter($filters)->latest()->orderByDesc('id'),
            $request,
            StockMutationResource::class
        );
    }
}
