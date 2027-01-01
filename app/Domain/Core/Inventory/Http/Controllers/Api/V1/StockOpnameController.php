<?php

namespace App\Domain\Core\Inventory\Http\Controllers\Api\V1;

use App\Domain\Core\Inventory\Http\Requests\StoreStockOpnameItemRequest;
use App\Domain\Core\Inventory\Http\Requests\StoreStockOpnameRequest;
use App\Domain\Core\Inventory\Http\Requests\UpdateStockOpnameItemRequest;
use App\Domain\Core\Inventory\Http\Requests\UpdateStockOpnameRequest;
use App\Domain\Core\Inventory\Http\Resources\StockOpnameResource;
use App\Domain\Core\Inventory\Models\StockOpname;
use App\Domain\Core\Inventory\Models\StockOpnameItem;
use App\Domain\Core\Inventory\Services\StockOpnameService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockOpnameController extends Controller
{
    public function __construct(private readonly StockOpnameService $stockOpnames) {}

    /** Daftar stock opname outlet aktif */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:draft,finalized'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        return Pagination::collection(
            StockOpname::query()->with(['creator:id,name', 'finalizer:id,name'])->withCount('items')->filter($filters)->latest()->orderByDesc('id'),
            $request,
            StockOpnameResource::class
        );
    }

    /** Mulai stock opname */
    public function store(StoreStockOpnameRequest $request): JsonResponse
    {
        return $this->detail($this->stockOpnames->create($request->validated('notes'), $request->user()->id))->response()->setStatusCode(201);
    }

    /** Detail stock opname */
    public function show(StockOpname $stockOpname): StockOpnameResource
    {
        return $this->detail($stockOpname);
    }

    /** Ubah catatan stock opname */
    public function update(UpdateStockOpnameRequest $request, StockOpname $stockOpname): StockOpnameResource
    {
        $this->stockOpnames->update($stockOpname, $request->validated());

        return $this->detail($stockOpname);
    }

    /** Tambah produk ke stock opname */
    public function storeItem(StoreStockOpnameItemRequest $request, StockOpname $stockOpname): JsonResponse
    {
        $this->stockOpnames->addProduct($stockOpname, (int) $request->validated('product_id'));

        return $this->detail($stockOpname)->response()->setStatusCode(201);
    }

    /** Isi hitungan fisik satu produk */
    public function updateItem(UpdateStockOpnameItemRequest $request, StockOpname $stockOpname, StockOpnameItem $item): StockOpnameResource
    {
        $this->stockOpnames->countItem($stockOpname, $item, $request->physicalStock(), $request->validated('adjustment_reason'));

        return $this->detail($stockOpname);
    }

    /** Selesaikan stock opname */
    public function finalize(Request $request, StockOpname $stockOpname): StockOpnameResource
    {
        $this->stockOpnames->finalize($stockOpname, $request->user()->id);

        return $this->detail($stockOpname);
    }

    private function detail(StockOpname $stockOpname): StockOpnameResource
    {
        return new StockOpnameResource($stockOpname->refresh()->load(['creator:id,name', 'finalizer:id,name', 'items' => fn ($items) => $items->orderBy('id'), 'items.product:id,title,sku,barcode']));
    }
}
