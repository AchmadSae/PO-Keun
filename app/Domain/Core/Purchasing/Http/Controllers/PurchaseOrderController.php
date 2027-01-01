<?php

namespace App\Domain\Core\Purchasing\Http\Controllers;

use App\Domain\Core\Purchasing\Http\Requests\StorePurchaseOrderRequest;
use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use App\Domain\Core\Purchasing\Services\PurchaseOrderService;
use App\Domain\Core\Purchasing\Services\PurchasingOptions;
use App\Http\Controllers\Concerns\FlashesRefusals;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PurchaseOrderController extends Controller
{
    use FlashesRefusals;

    public function __construct(
        private readonly PurchaseOrderService $purchaseOrderService,
        private readonly PurchasingOptions $options
    ) {}

    public function index(Request $request)
    {
        $filters = [
            'status' => $request->input('status'),
            'supplier' => $request->input('supplier'),
            'search' => $request->input('search'),
        ];

        $query = PurchaseOrder::with([
            'supplier:id,name',
            'items',
            'creator:id,name',
        ])->withCount('items as items_count')
            ->orderByDesc('created_at');

        $query->filter($filters);

        $orders = $query->paginate(10)->withQueryString();
        $suppliers = $this->options->suppliers()->get();

        return Inertia::render('Dashboard/PurchaseOrders/Index', [
            'orders' => $orders,
            'filters' => $filters,
            'suppliers' => $suppliers,
        ]);
    }

    public function create()
    {
        $suppliers = $this->options->suppliers()->get();
        $products = $this->options->products()->get();

        return Inertia::render('Dashboard/PurchaseOrders/Create', [
            'suppliers' => $suppliers,
            'products' => $products,
        ]);
    }

    public function store(StorePurchaseOrderRequest $request)
    {
        $order = $this->purchaseOrderService->createOrder($request->validated(), $request->validated('items'), $request->user()->id);

        return redirect()
            ->route('purchase-orders.show', $order)
            ->with('success', 'Purchase order berhasil dibuat.');
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load([
            'supplier:id,name,phone,email,address',
            'items.product:id,title,sku,image',
            'goodsReceivings' => function ($q) {
                $q->with('items.product:id,title,sku')->orderByDesc('received_at');
            },
            'creator:id,name',
            'payable:id,purchase_order_id,total,paid,status,document_number',
        ]);

        return Inertia::render('Dashboard/PurchaseOrders/Show', [
            'order' => $purchaseOrder,
        ]);
    }

    public function placeOrder(PurchaseOrder $purchaseOrder)
    {
        return $this->orFlash(function () use ($purchaseOrder) {
            $this->purchaseOrderService->placeOrder($purchaseOrder);

            return redirect()
                ->route('purchase-orders.show', $purchaseOrder)
                ->with('success', 'Purchase order berhasil dipesan.');
        });
    }

    public function cancel(PurchaseOrder $purchaseOrder)
    {
        return $this->orFlash(function () use ($purchaseOrder) {
            $this->purchaseOrderService->cancelOrder($purchaseOrder);

            return redirect()
                ->route('purchase-orders.index')
                ->with('success', 'Purchase order dibatalkan.');
        });
    }
}
