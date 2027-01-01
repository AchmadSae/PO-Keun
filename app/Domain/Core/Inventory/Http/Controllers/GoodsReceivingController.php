<?php

namespace App\Domain\Core\Inventory\Http\Controllers;

use App\Domain\Core\Inventory\Http\Requests\StoreGoodsReceivingRequest;
use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Domain\Core\Inventory\Services\GoodsReceivingService;
use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use App\Http\Controllers\Concerns\FlashesRefusals;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GoodsReceivingController extends Controller
{
    use FlashesRefusals;

    public function __construct(
        private readonly GoodsReceivingService $goodsReceivingService
    ) {}

    public function index(Request $request)
    {
        $filters = [
            'search' => $request->input('search'),
            'purchase_order_id' => $request->input('purchase_order_id'),
        ];

        $query = GoodsReceiving::with([
            'purchaseOrder:id,document_number,status',
            'supplier:id,name',
            'receiver:id,name',
        ])->orderByDesc('received_at');

        $query->filter($filters);

        $receivings = $query->paginate(10)->withQueryString();

        return Inertia::render('Dashboard/GoodsReceivings/Index', [
            'receivings' => $receivings,
            'filters' => $filters,
        ]);
    }

    public function create(Request $request)
    {
        $purchaseOrderId = $request->input('purchase_order_id');

        $orders = PurchaseOrder::with([
            'supplier:id,name',
            'items.product:id,title,sku,requires_batch_tracking',
        ])->whereIn('status', PurchaseOrder::RECEIVABLE)
            ->orderByDesc('created_at')
            ->get();

        if ($purchaseOrderId) {
            $orders = $orders->where('id', $purchaseOrderId);
        }

        return Inertia::render('Dashboard/GoodsReceivings/Create', [
            'orders' => $orders,
        ]);
    }

    public function store(StoreGoodsReceivingRequest $request)
    {
        return $this->orFlash(function () use ($request) {
            $receiving = $this->goodsReceivingService->receiveById(
                $request->integer('purchase_order_id'),
                $request->validated('items'),
                $request->validated('notes'),
                $request->user()->id,
            );

            return redirect()
                ->route('goods-receivings.show', $receiving)
                ->with('success', 'Penerimaan barang berhasil dicatat.');
        });
    }

    public function show(GoodsReceiving $goodsReceiving)
    {
        $goodsReceiving->load([
            'purchaseOrder:id,document_number,status',
            'supplier:id,name',
            'items.product:id,title,sku,requires_batch_tracking',
            'items.purchaseOrderItem:id,unit_price',
            'receiver:id,name',
        ]);

        return Inertia::render('Dashboard/GoodsReceivings/Show', [
            'receiving' => $goodsReceiving,
        ]);
    }
}
