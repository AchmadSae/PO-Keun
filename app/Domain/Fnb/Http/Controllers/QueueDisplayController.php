<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Fnb\Models\FnbQueueDisplay;
use App\Domain\Fnb\Services\QueueDisplayService;
use App\Http\Controllers\Controller;
use Inertia\Inertia;

class QueueDisplayController extends Controller
{
    public function __construct(private readonly QueueDisplayService $queueDisplayService) {}

    /** The public queue-display page shell (no login), identified by its opaque token. */
    public function page(string $display_token)
    {
        return Inertia::render('Fnb/QueueDisplay', ['token' => $display_token]);
    }

    /** Polled by the display screen every few seconds. */
    public function data(string $display_token)
    {
        $display = FnbQueueDisplay::query()->where('token', $display_token)->first();

        if (! $display) {
            return response()->json(['success' => false, 'message' => 'Layar tidak ditemukan'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'outlet_name' => Outlet::find($display->outlet_id)?->name,
                ...$this->queueDisplayService->present($display->outlet_id),
            ],
        ]);
    }
}
