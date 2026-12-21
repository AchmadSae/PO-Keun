<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Core\Audit\Services\AuditLogService;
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
        private readonly AuditLogService $auditLogService,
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

        $before = $fnbOrderQueue->status;

        $this->kitchenQueueService->transition($fnbOrderQueue, $validated['status']);

        $this->auditLogService->log(
            event: 'fnb_order_queue.status_changed',
            module: 'kitchen',
            auditable: $fnbOrderQueue,
            description: "Status pesanan diubah dari \"{$before}\" ke \"{$validated['status']}\".",
            before: ['status' => $before],
            after: ['status' => $validated['status']]
        );

        return response()->json(['data' => ['status' => $fnbOrderQueue->fresh()->status]]);
    }
}
