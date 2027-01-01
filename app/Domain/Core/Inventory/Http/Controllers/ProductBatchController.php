<?php

namespace App\Domain\Core\Inventory\Http\Controllers;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Models\GoodsReceivingItem;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductBatchController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'product_id' => $request->input('product_id'),
            'status' => $request->input('status'),
        ];

        $batches = GoodsReceivingItem::query()
            ->batches($request->integer('product_id') ?: null, $filters['status'])
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Dashboard/ProductBatches/Index', [
            'batches' => $batches,
            'products' => Product::query()->where('requires_batch_tracking', true)->orderBy('title')->get(['id', 'title']),
            'filters' => $filters,
            'nearExpiryDays' => GoodsReceivingItem::NEAR_EXPIRY_DAYS,
        ]);
    }
}
