<?php

namespace App\Domain\Core\Customer\Http\Controllers;

use App\Domain\Core\Customer\Http\Requests\CustomerWithRegionRequest;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use App\Domain\Core\Customer\Services\CustomerHistoryService;
use App\Domain\Core\Customer\Services\CustomerSegmentationService;
use App\Domain\Core\Customer\Services\CustomerService;
use App\Domain\Core\Customer\Services\LoyaltyService;
use App\Http\Controllers\Controller;
use App\Models\Region\City;
use App\Models\Region\District;
use App\Models\Region\Province;
use App\Models\Region\Village;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MemberController extends Controller
{
    public function __construct(
        private readonly LoyaltyService $loyaltyService,
        private readonly CustomerSegmentationService $segmentationService,
        private readonly CustomerService $customers,
        private readonly CustomerHistoryService $history
    ) {}

    public function index(Request $request)
    {
        $status = $request->string('status')->value() ?: 'active';
        $search = trim((string) $request->string('search')->value());
        $tier = trim((string) $request->string('tier')->value());

        $members = Customer::query()
            ->members($status, $tier)
            ->search($search)
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Dashboard/Members/Index', [
            'members' => $members,
            'filters' => [
                'search' => $search,
                'tier' => $tier,
                'status' => $status,
            ],
            'tierOptions' => $this->loyaltyService->tierOptions(),
            'summary' => $this->history->memberSummary(),
        ]);
    }

    public function create()
    {
        return Inertia::render('Dashboard/Members/Create', [
            'provinces' => Province::select('code', 'name')->orderBy('name')->get(),
            'tierOptions' => $this->loyaltyService->tierOptions(),
        ]);
    }

    public function store(CustomerWithRegionRequest $request)
    {
        $this->customers->create($request->validated(), $request->boolean('is_loyalty_member', true));

        return to_route('members.index');
    }

    public function show(Customer $member)
    {
        $member->load('segments');
        $stats = $this->history->stats($member);
        $recentTransactions = $this->recentTransactions($member);
        $frequentProducts = $this->history->frequentProducts($member);
        $rewardHistory = $member->loyaltyPointHistories()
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
        $vouchers = $member->vouchers()
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (CustomerVoucher $voucher) => $this->loyaltyService->serializeVoucher($voucher) + [
                'is_active' => (bool) $voucher->is_active,
                'is_used' => (bool) $voucher->is_used,
            ]);

        return Inertia::render('Dashboard/Members/Show', [
            'member' => $member,
            'segments' => $this->segmentationService->serializeCustomerSegments($member),
            'stats' => $stats,
            'recentTransactions' => $recentTransactions,
            'frequentProducts' => $frequentProducts,
            'rewardHistory' => $rewardHistory,
            'vouchers' => $vouchers,
        ]);
    }

    public function edit(Customer $member)
    {
        return Inertia::render('Dashboard/Members/Edit', [
            'member' => $member,
            'tierOptions' => $this->loyaltyService->tierOptions(),
            'provinces' => Province::select('code', 'name')->orderBy('name')->get(),
            'regencies' => $member->province_id
                ? City::where('province_code', $member->province_id)->select('code', 'name')->orderBy('name')->get()
                : [],
            'districts' => $member->regency_id
                ? District::where('city_code', $member->regency_id)->select('code', 'name')->orderBy('name')->get()
                : [],
            'villages' => $member->district_id
                ? Village::where('district_code', $member->district_id)->select('code', 'name')->orderBy('name')->get()
                : [],
        ]);
    }

    public function update(CustomerWithRegionRequest $request, Customer $member)
    {
        $this->customers->update($member, $request->validated(), $request->boolean('is_loyalty_member', true));

        return to_route('members.show', $member);
    }

    private function recentTransactions(Customer $customer)
    {
        return $this->history->recentTransactions($customer)->map(fn ($transaction) => [
            'id' => $transaction->id,
            'invoice' => $transaction->invoice,
            'total' => $transaction->grand_total,
            'payment_method' => $transaction->payment_method,
            'date' => $transaction->created_at?->toISOString(),
        ]);
    }
}
