<?php

namespace App\Domain\Core\Customer\Http\Controllers;

use App\Domain\Core\Customer\Http\Requests\CustomerRequest;
use App\Domain\Core\Customer\Http\Requests\CustomerWithRegionRequest;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerSegment;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use App\Domain\Core\Customer\Services\CustomerHistoryService;
use App\Domain\Core\Customer\Services\CustomerSegmentationService;
use App\Domain\Core\Customer\Services\CustomerService;
use App\Domain\Core\Customer\Services\LoyaltyService;
use App\Http\Controllers\Concerns\FlashesRefusals;
use App\Http\Controllers\Controller;
use App\Models\Region\City;
use App\Models\Region\District;
use App\Models\Region\Province;
use App\Models\Region\Village;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CustomerController extends Controller
{
    use FlashesRefusals;

    public function __construct(
        private readonly LoyaltyService $loyaltyService,
        private readonly CustomerSegmentationService $segmentationService,
        private readonly CustomerService $customers,
        private readonly CustomerHistoryService $history
    ) {}

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        // get customers
        $customers = Customer::query()->search(request()->search)->latest()->paginate(5);

        // return inertia
        return Inertia::render('Dashboard/Customers/Index', [
            'customers' => $customers,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        $provinces = Province::select('code', 'name')->orderBy('name')->get();

        return Inertia::render('Dashboard/Customers/Create', [
            'provinces' => $provinces,
            'tierOptions' => $this->loyaltyService->tierOptions(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CustomerWithRegionRequest $request)
    {
        $this->customers->create($request->validated(), $request->boolean('is_loyalty_member'));

        return to_route('customers.index');
    }

    /**
     * Store a newly created customer via AJAX (returns JSON, no redirect)
     *
     * @return JsonResponse
     */
    public function storeAjax(CustomerRequest $request)
    {
        $customer = $this->customers->create($request->validated(), $request->boolean('is_loyalty_member'));

        return response()->json([
            'success' => true,
            'message' => 'Pelanggan berhasil ditambahkan',
            'customer' => $this->summary($customer),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function edit(Customer $customer)
    {
        $provinces = Province::select('code', 'name')->orderBy('name')->get();
        $regencies = $customer->province_id
            ? City::where('province_code', $customer->province_id)->select('code', 'name')->orderBy('name')->get()
            : [];
        $districts = $customer->regency_id
            ? District::where('city_code', $customer->regency_id)->select('code', 'name')->orderBy('name')->get()
            : [];
        $villages = $customer->district_id
            ? Village::where('district_code', $customer->district_id)->select('code', 'name')->orderBy('name')->get()
            : [];

        return Inertia::render('Dashboard/Customers/Edit', [
            'customer' => $customer,
            'tierOptions' => $this->loyaltyService->tierOptions(),
            'provinces' => $provinces,
            'regencies' => $regencies,
            'districts' => $districts,
            'villages' => $villages,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(CustomerWithRegionRequest $request, Customer $customer)
    {
        $this->customers->update($customer, $request->validated(), $request->boolean('is_loyalty_member'));

        return to_route('customers.index');
    }

    public function show(Customer $customer)
    {
        $customer->load('segments');
        $stats = $this->history->stats($customer);
        $recentTransactions = $this->recentTransactions($customer);
        $frequentProducts = $this->history->frequentProducts($customer);
        $rewardHistory = $customer->loyaltyPointHistories()
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn ($history) => [
                'id' => $history->id,
                'type' => $history->type,
                'points_delta' => (int) $history->points_delta,
                'amount_delta' => (int) $history->amount_delta,
                'balance_after' => (int) $history->balance_after,
                'reference' => $history->reference,
                'notes' => $history->notes,
                'created_at' => optional($history->created_at)?->format('d M Y H:i'),
            ]);
        $vouchers = $customer->vouchers()
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (CustomerVoucher $voucher) => $this->loyaltyService->serializeVoucher($voucher) + [
                'is_active' => (bool) $voucher->is_active,
                'is_used' => (bool) $voucher->is_used,
            ]);

        return Inertia::render('Dashboard/Customers/Show', [
            'customer' => $customer,
            'segments' => $this->segmentationService->serializeCustomerSegments($customer),
            'manualSegmentIds' => $this->segmentationService->manualSegmentIds($customer),
            'manualSegmentOptions' => $this->segmentationService->segmentOptions(CustomerSegment::TYPE_MANUAL),
            'stats' => $stats,
            'recentTransactions' => $recentTransactions,
            'frequentProducts' => $frequentProducts,
            'rewardHistory' => $rewardHistory,
            'vouchers' => $vouchers,
        ]);
    }

    public function syncSegments(Request $request, Customer $customer)
    {
        $validated = $request->validate([
            'segment_ids' => ['nullable', 'array'],
            'segment_ids.*' => ['integer', 'exists:customer_segments,id'],
        ]);

        $this->segmentationService->syncManualSegments($customer, $validated['segment_ids'] ?? []);

        return back()->with('success', 'Segment manual customer berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Customer $customer)
    {
        return $this->orFlash(function () use ($customer) {
            $this->customers->delete($customer);

            return back();
        });
    }

    /**
     * Get customer purchase history
     *
     * @return JsonResponse
     */
    public function getHistory(Customer $customer)
    {
        // Get transaction statistics
        $stats = $this->history->stats($customer);
        $recentTransactions = $this->recentTransactions($customer);
        $frequentProducts = $this->history->frequentProducts($customer);
        $loyaltyHistory = $customer->loyaltyPointHistories()
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn ($history) => [
                'id' => $history->id,
                'type' => $history->type,
                'points_delta' => (int) $history->points_delta,
                'amount_delta' => (int) $history->amount_delta,
                'reference' => $history->reference,
                'created_at' => optional($history->created_at)?->format('d M Y H:i'),
                'notes' => $history->notes,
            ]);
        $eligibleVouchers = $customer->vouchers()
            ->where('is_active', true)
            ->where('is_used', false)
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (CustomerVoucher $voucher) => $this->loyaltyService->serializeVoucher($voucher));

        return response()->json([
            'success' => true,
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->no_telp,
            ],
            'stats' => [
                'total_transactions' => (int) ($stats->total_transactions ?? 0),
                'total_spent' => (int) ($stats->total_spent ?? 0),
                'last_visit' => $stats->last_visit ? Carbon::parse($stats->last_visit)->format('d M Y') : null,
            ],
            'loyalty' => [
                'is_member' => (bool) $customer->is_loyalty_member,
                'member_code' => $customer->member_code,
                'tier' => $customer->loyalty_tier,
                'points' => (int) $customer->loyalty_points,
                'member_since' => optional($customer->loyalty_member_since)?->format('d M Y'),
            ],
            'recent_transactions' => $recentTransactions,
            'frequent_products' => $frequentProducts,
            'loyalty_history' => $loyaltyHistory,
            'eligible_vouchers' => $eligibleVouchers,
        ]);
    }

    public function upgradeToMember(Request $request, Customer $customer)
    {
        $validated = $request->validate([
            'loyalty_tier' => ['nullable', 'string', Rule::in(array_keys($this->loyaltyService->tiers()))],
        ]);

        $this->customers->setMembership($customer, true, $validated['loyalty_tier'] ?? null);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Pelanggan berhasil di-upgrade menjadi member.',
                'customer' => $this->summary($customer),
            ]);
        }

        return back()->with('success', 'Pelanggan berhasil di-upgrade menjadi member.');
    }

    private function summary(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'no_telp' => $customer->no_telp,
            'address' => $customer->address,
            'is_loyalty_member' => (bool) $customer->is_loyalty_member,
            'member_code' => $customer->member_code,
            'loyalty_tier' => $customer->loyalty_tier,
            'loyalty_points' => (int) $customer->loyalty_points,
        ];
    }

    private function recentTransactions(Customer $customer)
    {
        return $this->history->recentTransactions($customer)->map(fn ($t) => [
            'id' => $t->id,
            'invoice' => $t->invoice,
            'total' => $t->grand_total,
            'payment_method' => $t->payment_method,
            'date' => Carbon::parse($t->created_at)->format('d M Y H:i'),
        ]);
    }
}
