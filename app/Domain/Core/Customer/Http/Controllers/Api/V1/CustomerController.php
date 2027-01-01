<?php

namespace App\Domain\Core\Customer\Http\Controllers\Api\V1;

use App\Domain\Core\Customer\Http\Requests\CustomerRequest;
use App\Domain\Core\Customer\Http\Resources\CustomerResource;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Services\CustomerHistoryService;
use App\Domain\Core\Customer\Services\CustomerSegmentationService;
use App\Domain\Core\Customer\Services\CustomerService;
use App\Domain\Core\Customer\Services\LoyaltyService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerService $customers,
        private readonly CustomerHistoryService $history,
        private readonly CustomerSegmentationService $segments,
        private readonly LoyaltyService $loyalty
    ) {}

    /** Daftar pelanggan */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return Pagination::collection(Customer::query()->search($filters['search'] ?? null)->latest()->orderByDesc('id'), $request, CustomerResource::class);
    }

    /** Pilihan pelanggan untuk kasir, voucher, dan segmen */
    public function options(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return JsonResource::collection(
            Pagination::paginate(Customer::query()->search($filters['search'] ?? null)->orderBy('name')->orderBy('id'), $request)
                ->through(fn (Customer $customer) => [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'no_telp' => (string) $customer->no_telp,
                    'is_loyalty_member' => (bool) $customer->is_loyalty_member,
                    'loyalty_tier' => $customer->loyalty_tier,
                    'loyalty_points' => (int) $customer->loyalty_points,
                ])
        );
    }

    /** Detail pelanggan dan segmennya */
    public function show(Customer $customer): CustomerResource
    {
        return new CustomerResource($customer->load('segments'));
    }

    /** Tambah pelanggan atau member */
    public function store(CustomerRequest $request): JsonResponse
    {
        return (new CustomerResource($this->customers->create($request->validated(), $request->boolean('is_loyalty_member'))))->response()->setStatusCode(201);
    }

    /** Ubah pelanggan */
    public function update(CustomerRequest $request, Customer $customer): CustomerResource
    {
        // A client that does not send the membership does not end it.
        $member = $request->boolean('is_loyalty_member', $customer->is_loyalty_member);

        return new CustomerResource($this->customers->update($customer, $request->validated(), $member));
    }

    /** Hapus pelanggan */
    public function destroy(Customer $customer): Response
    {
        $this->customers->delete($customer);

        return response()->noContent();
    }

    /** Aktifkan atau nonaktifkan member */
    public function membership(Request $request, Customer $customer): CustomerResource
    {
        $validated = $request->validate([
            'active' => ['required', 'boolean'],
            'loyalty_tier' => ['nullable', 'string', Rule::in(array_keys($this->loyalty->tiers()))],
        ]);

        return new CustomerResource($this->customers->setMembership($customer, $request->boolean('active'), $validated['loyalty_tier'] ?? null));
    }

    /** Atur segmen manual pelanggan */
    public function syncSegments(Request $request, Customer $customer): CustomerResource
    {
        $validated = $request->validate([
            'segment_ids' => ['present', 'array'],
            'segment_ids.*' => ['integer', 'exists:customer_segments,id'],
        ]);
        $this->segments->syncManualSegments($customer, $validated['segment_ids']);

        return new CustomerResource($customer->load('segments'));
    }

    /** Riwayat belanja di outlet aktif, poin, dan voucher */
    public function history(Customer $customer): JsonResponse
    {
        $stats = $this->history->stats($customer);

        return response()->json(['data' => [
            'stats' => [
                'total_transactions' => (int) $stats->total_transactions,
                'total_spent' => (int) $stats->total_spent,
                'last_visit' => $stats->last_visit ? now()->parse($stats->last_visit) : null,
            ],
            'recent_transactions' => $this->history->recentTransactions($customer)
                ->map(fn ($sale) => $sale->only(['id', 'invoice', 'grand_total', 'payment_method', 'payment_status', 'created_at'])),
            'frequent_products' => $this->history->frequentProducts($customer)
                ->map(fn ($product) => ['id' => $product->id, 'title' => $product->title, 'total_qty' => (int) $product->total_qty]),
            'loyalty_history' => $customer->loyaltyPointHistories()->latest()->orderByDesc('id')->limit(15)->get()
                ->map(fn ($entry) => $entry->only(['id', 'type', 'points_delta', 'amount_delta', 'balance_after', 'reference', 'notes', 'created_at'])),
            'vouchers' => $customer->vouchers()->latest()->orderByDesc('id')->limit(10)->get()
                ->map(fn ($voucher) => $this->loyalty->serializeVoucher($voucher)),
        ]]);
    }
}
