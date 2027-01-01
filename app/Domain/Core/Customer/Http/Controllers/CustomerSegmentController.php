<?php

namespace App\Domain\Core\Customer\Http\Controllers;

use App\Domain\Core\Customer\Http\Requests\CustomerSegmentRequest;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerSegment;
use App\Domain\Core\Customer\Services\CustomerSegmentationService;
use App\Http\Controllers\Concerns\FlashesRefusals;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CustomerSegmentController extends Controller
{
    use FlashesRefusals;

    public function __construct(
        private readonly CustomerSegmentationService $segmentationService
    ) {}

    public function index(Request $request)
    {
        $this->segmentationService->ensureDefaultAutoSegments();

        $filters = [
            'search' => $request->input('search'),
            'type' => $request->input('type'),
        ];

        $segments = CustomerSegment::query()
            ->withCount('memberships')
            ->when($filters['search'], fn ($query, $search) => $query->where('name', 'ilike', '%'.$search.'%'))
            ->when($filters['type'], fn ($query, $type) => $query->where('type', $type))
            ->orderBy('type')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Dashboard/CustomerSegments/Index', [
            'segments' => $segments,
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        return Inertia::render('Dashboard/CustomerSegments/Create', [
            'segment' => null,
        ]);
    }

    public function store(CustomerSegmentRequest $request)
    {
        $this->segmentationService->create($request->validated());

        return redirect()
            ->route('customer-segments.index')
            ->with('success', 'Segment customer berhasil dibuat.');
    }

    public function show(CustomerSegment $customerSegment)
    {
        $customerSegment->load([
            'memberships.customer' => fn ($query) => $query->select('id', 'name', 'no_telp', 'is_loyalty_member', 'loyalty_tier', 'last_purchase_at'),
        ]);

        return Inertia::render('Dashboard/CustomerSegments/Show', [
            'segment' => [
                ...$customerSegment->toArray(),
                'stats' => $this->segmentationService->segmentStats($customerSegment),
                'memberships' => $customerSegment->memberships
                    ->sortByDesc('matched_at')
                    ->values()
                    ->map(fn ($membership) => [
                        'id' => $membership->id,
                        'source' => $membership->source,
                        'matched_at' => optional($membership->matched_at)?->toIso8601String(),
                        'customer' => $membership->customer ? [
                            'id' => $membership->customer->id,
                            'name' => $membership->customer->name,
                            'no_telp' => $membership->customer->no_telp,
                            'is_loyalty_member' => (bool) $membership->customer->is_loyalty_member,
                            'loyalty_tier' => $membership->customer->loyalty_tier,
                            'last_purchase_at' => optional($membership->customer->last_purchase_at)?->toIso8601String(),
                        ] : null,
                    ])
                    ->all(),
            ],
            'customers' => Customer::query()
                ->orderBy('name')
                ->get(['id', 'name', 'no_telp', 'is_loyalty_member', 'loyalty_tier']),
        ]);
    }

    public function edit(CustomerSegment $customerSegment)
    {
        return Inertia::render('Dashboard/CustomerSegments/Edit', [
            'segment' => $customerSegment,
        ]);
    }

    public function update(CustomerSegmentRequest $request, CustomerSegment $customerSegment)
    {
        $this->segmentationService->update($customerSegment, $request->validated());

        return redirect()
            ->route('customer-segments.show', $customerSegment)
            ->with('success', 'Segment customer berhasil diperbarui.');
    }

    public function destroy(CustomerSegment $customerSegment)
    {
        $customerSegment->delete();

        return redirect()
            ->route('customer-segments.index')
            ->with('success', 'Segment customer berhasil dihapus.');
    }

    public function storeMember(Request $request, CustomerSegment $customerSegment)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
        ]);

        return $this->orFlash(function () use ($customerSegment, $validated) {
            $this->segmentationService->addToManualSegment($customerSegment, Customer::findOrFail($validated['customer_id']));

            return back()->with('success', 'Customer ditambahkan ke segment manual.');
        });
    }

    public function destroyMember(CustomerSegment $customerSegment, Customer $customer)
    {
        return $this->orFlash(function () use ($customerSegment, $customer) {
            $this->segmentationService->removeFromManualSegment($customerSegment, $customer);

            return back()->with('success', 'Customer dihapus dari segment manual.');
        });
    }
}
