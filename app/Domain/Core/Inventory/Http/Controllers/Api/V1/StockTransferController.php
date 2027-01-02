<?php

namespace App\Domain\Core\Inventory\Http\Controllers\Api\V1;

use App\Domain\Core\Inventory\Http\Requests\StoreStockTransferRequest;
use App\Domain\Core\Inventory\Http\Resources\StockTransferResource;
use App\Domain\Core\Inventory\Models\StockTransfer;
use App\Domain\Core\Inventory\Services\StockTransferService;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class StockTransferController extends Controller
{
    public function __construct(
        private readonly StockTransferService $stockTransfers,
        private readonly CurrentOutlet $currentOutlet
    ) {}

    /** Daftar transfer stok dari dan ke outlet aktif */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:draft,in_transit,completed,cancelled'],
        ]);

        return Pagination::collection(
            StockTransfer::query()->involving($this->currentOutlet->idOrDefault())
                ->with(['fromOutlet:id,name', 'toOutlet:id,name'])->withCount('items')->filter($filters)->latest()->orderByDesc('id'),
            $request,
            StockTransferResource::class
        );
    }

    /**
     * Outlet tujuan yang bisa dipilih
     *
     * @response array{data: list<array{id: int, name: string}>}
     */
    public function outlets(): AnonymousResourceCollection
    {
        return JsonResource::collection($this->stockTransfers->destinations($this->currentOutlet->idOrDefault()));
    }

    /** Buat transfer stok dari outlet aktif */
    public function store(StoreStockTransferRequest $request): JsonResponse
    {
        $transfer = $this->stockTransfers->create(
            fromOutletId: $this->currentOutlet->idOrDefault(),
            toOutletId: $request->integer('to_outlet_id'),
            items: $request->validated('items'),
            notes: $request->validated('notes'),
            userId: $request->user()->id,
        );

        return $this->detail($transfer)->response()->setStatusCode(201);
    }

    /** Detail transfer stok */
    public function show(StockTransfer $stockTransfer): StockTransferResource
    {
        return $this->detail($stockTransfer);
    }

    /** Kirim transfer: stok keluar dari outlet asal */
    public function send(Request $request, StockTransfer $stockTransfer): StockTransferResource
    {
        $this->assertVisible($stockTransfer);
        $this->stockTransfers->assertAtSource($stockTransfer);

        return $this->detail($this->stockTransfers->send($stockTransfer, $request->user()->id));
    }

    /** Terima transfer: stok masuk ke outlet tujuan */
    public function receive(Request $request, StockTransfer $stockTransfer): StockTransferResource
    {
        $this->assertVisible($stockTransfer);
        $this->stockTransfers->assertAtDestination($stockTransfer);

        return $this->detail($this->stockTransfers->receive($stockTransfer, $request->user()->id));
    }

    /** Batalkan transfer yang belum dikirim */
    public function cancel(Request $request, StockTransfer $stockTransfer): StockTransferResource
    {
        $this->assertVisible($stockTransfer);
        $this->stockTransfers->assertAtSource($stockTransfer);

        return $this->detail($this->stockTransfers->cancel($stockTransfer, $request->user()->id));
    }

    private function detail(StockTransfer $stockTransfer): StockTransferResource
    {
        $this->assertVisible($stockTransfer);

        return new StockTransferResource($stockTransfer->refresh()->load([
            'fromOutlet:id,name', 'toOutlet:id,name', 'creator:id,name', 'sender:id,name', 'receiver:id,name', 'canceller:id,name',
            'items.product:id,title,sku,barcode',
        ]));
    }

    /** A transfer between two other outlets does not exist for this one. */
    private function assertVisible(StockTransfer $stockTransfer): void
    {
        abort_unless(in_array($this->currentOutlet->idOrDefault(), [$stockTransfer->from_outlet_id, $stockTransfer->to_outlet_id], true), 404);
    }
}
