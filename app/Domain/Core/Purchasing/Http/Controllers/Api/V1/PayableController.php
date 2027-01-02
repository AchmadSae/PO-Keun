<?php

namespace App\Domain\Core\Purchasing\Http\Controllers\Api\V1;

use App\Domain\Core\Purchasing\Http\Requests\PayPayableRequest;
use App\Domain\Core\Purchasing\Http\Requests\StorePayableRequest;
use App\Domain\Core\Purchasing\Http\Resources\PayableResource;
use App\Domain\Core\Purchasing\Http\Resources\SupplierResource;
use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Domain\Core\Purchasing\Services\PayableService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class PayableController extends Controller
{
    public function __construct(private readonly PayableService $payables) {}

    /** Daftar hutang */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:unpaid,partial,paid,overdue'],
            'supplier' => ['nullable', 'integer'],
            'invoice' => ['nullable', 'string', 'max:100'],
            'due_from' => ['nullable', 'date'],
            'due_to' => ['nullable', 'date'],
        ]);

        return Pagination::collection(
            Payable::query()->with('supplier:id,name')->filter($filters)->orderByDesc('created_at')->orderByDesc('id'),
            $request,
            PayableResource::class
        );
    }

    /** Catat hutang manual */
    public function store(StorePayableRequest $request): JsonResponse
    {
        return $this->detail($this->payables->create($request->validated()))->response()->setStatusCode(201);
    }

    /** Detail hutang dan pembayarannya */
    public function show(Payable $payable): PayableResource
    {
        return $this->detail($payable);
    }

    /** Bayar hutang */
    public function pay(PayPayableRequest $request, Payable $payable): JsonResponse
    {
        $this->payables->pay($payable, $request->validated(), $request->user()->id);

        return $this->detail($payable)->response()->setStatusCode(201);
    }

    /** Rekap hutang satu supplier */
    public function supplierStatement(Request $request): JsonResponse
    {
        $validated = $request->validate(['supplier_id' => ['required', 'integer', 'exists:suppliers,id']]);
        $supplier = Supplier::findOrFail($validated['supplier_id']);
        $statement = $this->payables->statement($supplier);

        return response()->json(['data' => [
            'supplier' => new SupplierResource($supplier),
            'payables' => PayableResource::collection($statement['payables']),
            /** @var list<array{bucket: string, count: int, total: int, paid: int, remaining: int}> */
            'aging_summary' => $statement['aging_summary'],
            /** @var int */
            'total_outstanding' => $statement['total_outstanding'],
        ]]);
    }

    /**
     * Rekening untuk membayar hutang
     *
     * @response array{data: list<array{id: int, bank_name: string, account_number: string, account_name: string, logo: string|null, logo_url: string|null}>}
     */
    public function bankAccounts(): AnonymousResourceCollection
    {
        return JsonResource::collection($this->payables->bankAccounts());
    }

    private function detail(Payable $payable): PayableResource
    {
        return new PayableResource($payable->load([
            'supplier:id,name',
            'payments' => fn ($payments) => $payments->orderByDesc('paid_at')->orderByDesc('id'),
            'payments.bankAccount:id,bank_name,account_number,account_name', 'payments.user:id,name',
        ]));
    }
}
