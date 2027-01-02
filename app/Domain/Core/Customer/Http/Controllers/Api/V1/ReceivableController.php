<?php

namespace App\Domain\Core\Customer\Http\Controllers\Api\V1;

use App\Domain\Core\Customer\Http\Requests\PayReceivableRequest;
use App\Domain\Core\Customer\Http\Resources\CustomerResource;
use App\Domain\Core\Customer\Http\Resources\ReceivableResource;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Customer\Services\ReceivableService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class ReceivableController extends Controller
{
    public function __construct(private readonly ReceivableService $receivables) {}

    /** Daftar piutang outlet aktif */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:unpaid,partial,paid,overdue'],
            'customer' => ['nullable', 'integer'],
            'invoice' => ['nullable', 'string', 'max:100'],
            'due_from' => ['nullable', 'date'],
            'due_to' => ['nullable', 'date'],
        ]);

        return Pagination::collection(
            Receivable::query()->with('customer:id,name,no_telp')->filter($filters)->orderByDesc('created_at')->orderByDesc('id'),
            $request,
            ReceivableResource::class
        );
    }

    /** Detail piutang dan pembayarannya */
    public function show(Receivable $receivable): ReceivableResource
    {
        return $this->detail($receivable);
    }

    /** Catat pembayaran piutang */
    public function pay(PayReceivableRequest $request, Receivable $receivable): JsonResponse
    {
        $this->receivables->pay($receivable, $request->validated(), $request->user()->id);

        return $this->detail($receivable)->response()->setStatusCode(201);
    }

    /** Simpan catatan penagihan */
    public function updateCollectionNotes(Request $request, Receivable $receivable): ReceivableResource
    {
        $validated = $request->validate(['collection_notes' => ['nullable', 'string', 'max:2000']]);
        $receivable->update(['collection_notes' => $validated['collection_notes'] ?? null]);

        return $this->detail($receivable);
    }

    /** Umur piutang, pelanggan dengan piutang terbesar, dan tingkat penagihan */
    public function aging(): JsonResponse
    {
        return response()->json(['data' => [
            'aging_summary' => $this->receivables->getAgingSummary(),
            'top_customers' => $this->receivables->getTopCustomersByReceivable(10),
            'collection_rate' => $this->receivables->getCollectionRate(),
        ]]);
    }

    /** Rekap piutang satu pelanggan */
    public function customerStatement(Request $request): JsonResponse
    {
        $validated = $request->validate(['customer_id' => ['required', 'integer', 'exists:customers,id']]);
        $statement = $this->receivables->getCustomerStatement((int) $validated['customer_id']);

        return response()->json(['data' => [
            'customer' => new CustomerResource($statement['customer']),
            'receivables' => ReceivableResource::collection($statement['receivables']),
            /** @var int */
            'total_outstanding' => $statement['total_outstanding'],
            /** @var int */
            'total_paid' => $statement['total_paid'],
        ]]);
    }

    /**
     * Rekening untuk menerima pembayaran piutang
     *
     * @response array{data: list<array{id: int, bank_name: string, account_number: string, account_name: string, logo: string|null, logo_url: string|null}>}
     */
    public function bankAccounts(): AnonymousResourceCollection
    {
        return JsonResource::collection($this->receivables->bankAccounts());
    }

    private function detail(Receivable $receivable): ReceivableResource
    {
        return new ReceivableResource($receivable->load([
            'customer:id,name,no_telp',
            'payments' => fn ($payments) => $payments->orderByDesc('paid_at')->orderByDesc('id'),
            'payments.bankAccount:id,bank_name,account_number,account_name', 'payments.user:id,name',
        ]));
    }
}
