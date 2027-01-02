<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Services\KitchenQueueService;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class KitchenController extends Controller
{
    public function __construct(
        private readonly KitchenQueueService $kitchenQueueService,
        private readonly CurrentOutlet $currentOutlet
    ) {}

    public function index()
    {
        return Inertia::render('Dashboard/Kitchen/Index', [
            'orders' => $this->kitchenQueueService->forOutlet($this->currentOutlet->idOrDefault()),
        ]);
    }

    /** Polled every few seconds by the kitchen screen (P4-05); no sockets. */
    public function data()
    {
        return response()->json([
            'data' => $this->kitchenQueueService->forOutlet($this->currentOutlet->idOrDefault()),
        ]);
    }

    public function updateStatus(Request $request, FnbOrderQueue $fnbOrderQueue)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(FnbOrderQueue::STATUSES)],
        ]);

        $this->kitchenQueueService->transition($fnbOrderQueue, $validated['status']);

        return response()->json(['data' => ['status' => $fnbOrderQueue->fresh()->status]]);
    }
}
