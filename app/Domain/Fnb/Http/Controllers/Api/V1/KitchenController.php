<?php

namespace App\Domain\Fnb\Http\Controllers\Api\V1;

use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Services\KitchenQueueService;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KitchenController extends Controller
{
    public function __construct(private readonly KitchenQueueService $kitchen) {}

    /** Pesanan dapur yang belum selesai di outlet aktif */
    public function index(CurrentOutlet $currentOutlet): JsonResponse
    {
        return response()->json(['data' => $this->kitchen->forOutlet($currentOutlet->idOrDefault())]);
    }

    /** Ubah status pesanan dapur */
    public function updateStatus(Request $request, FnbOrderQueue $fnbOrderQueue): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', Rule::in(FnbOrderQueue::STATUSES)]]);

        return response()->json(['data' => $this->kitchen->transition($fnbOrderQueue, $validated['status'])->only(['id', 'status'])]);
    }
}
