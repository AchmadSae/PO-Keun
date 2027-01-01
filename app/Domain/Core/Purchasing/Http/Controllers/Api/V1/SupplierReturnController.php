<?php

namespace App\Domain\Core\Purchasing\Http\Controllers\Api\V1;

use App\Domain\Core\Purchasing\Http\Requests\StoreSupplierReturnRequest;
use App\Domain\Core\Purchasing\Http\Resources\SupplierReturnResource;
use App\Domain\Core\Purchasing\Models\SupplierReturn;
use App\Domain\Core\Purchasing\Services\SupplierReturnService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupplierReturnController extends Controller
{
    public function __construct(private readonly SupplierReturnService $supplierReturns) {}

    /** Daftar retur supplier outlet aktif */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:draft,completed,cancelled'],
            'supplier' => ['nullable', 'integer'],
        ]);

        return Pagination::collection(
            SupplierReturn::query()->with(['supplier:id,name', 'creator:id,name'])->withCount('items')->filter($filters)->orderByDesc('created_at')->orderByDesc('id'),
            $request,
            SupplierReturnResource::class
        );
    }

    /** Buat retur supplier */
    public function store(StoreSupplierReturnRequest $request): JsonResponse
    {
        $return = $this->supplierReturns->createReturn($request->validated(), $request->validated('items'), $request->user()->id);

        return $this->detail($return)->response()->setStatusCode(201);
    }

    /** Detail retur supplier */
    public function show(SupplierReturn $supplierReturn): SupplierReturnResource
    {
        return $this->detail($supplierReturn);
    }

    /** Selesaikan retur: stok keluar dan hutang berkurang */
    public function complete(SupplierReturn $supplierReturn): SupplierReturnResource
    {
        $this->supplierReturns->complete($supplierReturn);

        return $this->detail($supplierReturn);
    }

    /** Batalkan retur yang masih draft */
    public function cancel(SupplierReturn $supplierReturn): SupplierReturnResource
    {
        $this->supplierReturns->cancel($supplierReturn);

        return $this->detail($supplierReturn);
    }

    private function detail(SupplierReturn $supplierReturn): SupplierReturnResource
    {
        return new SupplierReturnResource($supplierReturn->load(['supplier:id,name', 'creator:id,name', 'items.product:id,title,sku']));
    }
}
