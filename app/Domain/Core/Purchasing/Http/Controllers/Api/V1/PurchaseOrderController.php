<?php

namespace App\Domain\Core\Purchasing\Http\Controllers\Api\V1;

use App\Domain\Core\Purchasing\Http\Requests\StorePurchaseOrderRequest;
use App\Domain\Core\Purchasing\Http\Resources\PurchaseOrderResource;
use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use App\Domain\Core\Purchasing\Services\PurchaseOrderService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PurchaseOrderController extends Controller
{
    public function __construct(private readonly PurchaseOrderService $purchaseOrders) {}

    /** Daftar PO */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:draft,ordered,partial_received,completed,cancelled'],
            'supplier' => ['nullable', 'integer'],
            'receivable' => ['nullable', 'boolean'],
        ]);

        return Pagination::collection(
            PurchaseOrder::query()->with(['supplier:id,name', 'creator:id,name'])->withCount('items')->filter($filters)
                ->when($request->boolean('receivable'), fn ($query) => $query->whereIn('status', PurchaseOrder::RECEIVABLE))
                ->orderByDesc('created_at')->orderByDesc('id'),
            $request,
            PurchaseOrderResource::class
        );
    }

    /** Buat PO */
    public function store(StorePurchaseOrderRequest $request): JsonResponse
    {
        $order = $this->purchaseOrders->createOrder($request->validated(), $request->validated('items'), $request->user()->id);

        return $this->detail($order)->response()->setStatusCode(201);
    }

    /** Detail PO, dengan sisa yang belum diterima dan hutangnya */
    public function show(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        return $this->detail($purchaseOrder);
    }

    /** Pesan PO ke supplier */
    public function place(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        $this->purchaseOrders->placeOrder($purchaseOrder);

        return $this->detail($purchaseOrder);
    }

    /** Batalkan PO */
    public function cancel(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        $this->purchaseOrders->cancelOrder($purchaseOrder);

        return $this->detail($purchaseOrder);
    }

    private function detail(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        return new PurchaseOrderResource($purchaseOrder->load([
            'supplier:id,name', 'creator:id,name', 'payable',
            'items' => fn ($items) => $items->orderBy('id'), 'items.product:id,title,sku,requires_batch_tracking',
        ]));
    }
}
