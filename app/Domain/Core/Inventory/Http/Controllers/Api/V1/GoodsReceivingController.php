<?php

namespace App\Domain\Core\Inventory\Http\Controllers\Api\V1;

use App\Domain\Core\Inventory\Http\Requests\StoreGoodsReceivingRequest;
use App\Domain\Core\Inventory\Http\Resources\GoodsReceivingResource;
use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Domain\Core\Inventory\Services\GoodsReceivingService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GoodsReceivingController extends Controller
{
    /** Daftar penerimaan barang outlet aktif */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'purchase_order_id' => ['nullable', 'integer'],
            'supplier_id' => ['nullable', 'integer'],
        ]);

        return Pagination::collection(
            GoodsReceiving::query()->with(['purchaseOrder:id,document_number,status', 'supplier:id,name', 'receiver:id,name'])
                ->filter($filters)->orderByDesc('received_at')->orderByDesc('id'),
            $request,
            GoodsReceivingResource::class
        );
    }

    /** Terima barang dari PO */
    public function store(StoreGoodsReceivingRequest $request, GoodsReceivingService $goodsReceivings): JsonResponse
    {
        $receiving = $goodsReceivings->receiveById(
            $request->integer('purchase_order_id'),
            $request->validated('items'),
            $request->validated('notes'),
            $request->user()->id,
        );

        return $this->detail($receiving)->response()->setStatusCode(201);
    }

    /** Detail penerimaan barang */
    public function show(GoodsReceiving $goodsReceiving): GoodsReceivingResource
    {
        return $this->detail($goodsReceiving);
    }

    private function detail(GoodsReceiving $goodsReceiving): GoodsReceivingResource
    {
        return new GoodsReceivingResource($goodsReceiving->load([
            'purchaseOrder:id,document_number,status', 'supplier:id,name', 'receiver:id,name',
            'items.product:id,title,sku', 'items.purchaseOrderItem:id,unit_price',
        ]));
    }
}
