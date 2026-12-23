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
    private const NEAR_EXPIRY_DAYS = 30;

    public function index(Request $request): Response
    {
        $filters = [
            'product_id' => $request->input('product_id'),
            'status' => $request->input('status'),
        ];

        $today = now()->toDateString();
        $nearExpiryDate = now()->addDays(self::NEAR_EXPIRY_DAYS)->toDateString();

        $batches = GoodsReceivingItem::query()
            ->whereNotNull('batch_number')
            ->whereHas('goodsReceiving')
            ->with([
                'product:id,title,barcode,sku',
                'goodsReceiving:id,document_number,outlet_id,received_at',
                'goodsReceiving.outlet:id,name',
            ])
            ->when($filters['product_id'], fn ($q, $id) => $q->where('product_id', $id))
            ->when($filters['status'] === 'expired', fn ($q) => $q->whereDate('expiry_date', '<', $today))
            ->when($filters['status'] === 'expiring_soon', fn ($q) => $q->whereDate('expiry_date', '>=', $today)->whereDate('expiry_date', '<=', $nearExpiryDate))
            ->orderByRaw('expiry_date is null')
            ->orderBy('expiry_date')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Dashboard/ProductBatches/Index', [
            'batches' => $batches,
            'products' => Product::query()->where('requires_batch_tracking', true)->orderBy('title')->get(['id', 'title']),
            'filters' => $filters,
            'nearExpiryDays' => self::NEAR_EXPIRY_DAYS,
        ]);
    }
}
