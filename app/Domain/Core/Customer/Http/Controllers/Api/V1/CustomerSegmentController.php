<?php

namespace App\Domain\Core\Customer\Http\Controllers\Api\V1;

use App\Domain\Core\Customer\Http\Requests\CustomerSegmentRequest;
use App\Domain\Core\Customer\Http\Resources\CustomerSegmentResource;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerSegment;
use App\Domain\Core\Customer\Services\CustomerSegmentationService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;

class CustomerSegmentController extends Controller
{
    public function __construct(private readonly CustomerSegmentationService $segments) {}

    /** Daftar segmen pelanggan */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'in:manual,auto'],
        ]);
        $this->segments->ensureDefaultAutoSegments();

        return Pagination::collection(
            CustomerSegment::query()->withCount('memberships')
                ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('name', 'ilike', "%{$search}%"))
                ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
                ->orderBy('type')->orderBy('name')->orderBy('id'),
            $request,
            CustomerSegmentResource::class
        );
    }

    /** Pilihan segmen aktif */
    public function options(): JsonResponse
    {
        return response()->json(['data' => $this->segments->segmentOptions()]);
    }

    /** Detail segmen */
    public function show(CustomerSegment $customerSegment): CustomerSegmentResource
    {
        return new CustomerSegmentResource($customerSegment->loadCount('memberships'));
    }

    /** Buat segmen */
    public function store(CustomerSegmentRequest $request): JsonResponse
    {
        return (new CustomerSegmentResource($this->segments->create($request->validated())->loadCount('memberships')))->response()->setStatusCode(201);
    }

    /** Ubah segmen */
    public function update(CustomerSegmentRequest $request, CustomerSegment $customerSegment): CustomerSegmentResource
    {
        return new CustomerSegmentResource($this->segments->update($customerSegment, $request->validated())->loadCount('memberships'));
    }

    /** Hapus segmen */
    public function destroy(CustomerSegment $customerSegment): Response
    {
        $customerSegment->delete();

        return response()->noContent();
    }

    /** Pelanggan dalam satu segmen */
    public function members(Request $request, CustomerSegment $customerSegment): AnonymousResourceCollection
    {
        return JsonResource::collection(
            Pagination::paginate($customerSegment->memberships()->getQuery()->with('customer')->orderByDesc('matched_at')->orderByDesc('id'), $request)
                ->through(fn ($membership) => [
                    'id' => $membership->customer->id,
                    'name' => $membership->customer->name,
                    'no_telp' => (string) $membership->customer->no_telp,
                    'is_loyalty_member' => (bool) $membership->customer->is_loyalty_member,
                    'loyalty_tier' => $membership->customer->loyalty_tier,
                    'source' => $membership->source,
                    'matched_at' => $membership->matched_at,
                ])
        );
    }

    /** Tambah pelanggan ke segmen manual */
    public function storeMember(Request $request, CustomerSegment $customerSegment): JsonResponse
    {
        $validated = $request->validate(['customer_id' => ['required', 'integer', 'exists:customers,id']]);
        $this->segments->addToManualSegment($customerSegment, Customer::findOrFail($validated['customer_id']));

        return (new CustomerSegmentResource($customerSegment->loadCount('memberships')))->response()->setStatusCode(201);
    }

    /** Keluarkan pelanggan dari segmen manual */
    public function destroyMember(CustomerSegment $customerSegment, Customer $customer): Response
    {
        $this->segments->removeFromManualSegment($customerSegment, $customer);

        return response()->noContent();
    }
}
