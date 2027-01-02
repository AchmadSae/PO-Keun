<?php

namespace App\Domain\Fnb\Http\Controllers\Api\V1;

use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Fnb\Models\FnbQueueDisplay;
use App\Domain\Fnb\Services\QueueDisplayService;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** The link of the current outlet's public queue screen. */
class QueueDisplayController extends Controller
{
    /** Link layar antrean outlet aktif */
    public function show(CurrentOutlet $currentOutlet): JsonResponse
    {
        return $this->present(FnbQueueDisplay::query()->where('outlet_id', $currentOutlet->idOrDefault())->first());
    }

    /** Buat token layar antrean baru */
    public function issue(CurrentOutlet $currentOutlet, QueueDisplayService $displays): JsonResponse
    {
        return $this->present($displays->issueToken(Outlet::findOrFail($currentOutlet->idOrDefault())), 201);
    }

    private function present(?FnbQueueDisplay $display, int $status = 200): JsonResponse
    {
        return response()->json(['data' => [
            'token' => $display?->token,
            'url' => $display ? route('fnb.queue.display', $display->token) : null,
        ]], $status);
    }
}
