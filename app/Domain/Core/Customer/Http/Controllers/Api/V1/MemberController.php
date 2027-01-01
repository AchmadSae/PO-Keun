<?php

namespace App\Domain\Core\Customer\Http\Controllers\Api\V1;

use App\Domain\Core\Customer\Http\Resources\CustomerResource;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Services\CustomerHistoryService;
use App\Domain\Core\Customer\Services\LoyaltyService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MemberController extends Controller
{
    public function __construct(
        private readonly CustomerHistoryService $history,
        private readonly LoyaltyService $loyalty
    ) {}

    /** Daftar member, aktif dan nonaktif */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:active,inactive'],
            'tier' => ['nullable', 'string', 'max:30'],
        ]);

        return Pagination::collection(
            Customer::query()->members($filters['status'] ?? null, $filters['tier'] ?? null)->search($filters['search'] ?? null)->latest()->orderByDesc('id'),
            $request,
            CustomerResource::class
        );
    }

    /** Ringkasan member; omzet dari outlet aktif */
    public function summary(): JsonResponse
    {
        return response()->json(['data' => $this->history->memberSummary()]);
    }

    /** Pilihan tier member */
    public function tiers(): JsonResponse
    {
        return response()->json(['data' => $this->loyalty->tierOptions()]);
    }
}
