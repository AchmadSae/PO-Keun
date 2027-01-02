<?php

namespace App\Domain\Core\Sales\Http\Controllers\Api\V1;

use App\Domain\Core\Sales\Http\Resources\CartItemResource;
use App\Domain\Core\Sales\Services\CartService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

class HeldCartController extends Controller
{
    public function __construct(private readonly CartService $carts) {}

    /**
     * Daftar pesanan yang ditahan kasir ini
     *
     * @response array{data: list<array{
     *     hold_id: string, label: string|null, held_at: string|null, items_count: int, total: int, items: list<CartItemResource>,
     *     order: array{order_type: 'dine_in'|'takeaway', table: array{id: int, name: string}|null}|null,
     * }>}
     */
    public function index(Request $request): JsonResponse
    {
        $orders = $this->carts->heldOrders($request->user()->id);
        $held = $this->carts->held($request->user()->id)->map(fn (Collection $lines, string $holdId) => [
            'hold_id' => $holdId,
            'label' => $lines->first()->hold_label,
            'held_at' => $lines->first()->held_at?->toIso8601String(),
            'items_count' => (int) $lines->sum('qty'),
            'total' => $this->carts->total($lines),
            'items' => CartItemResource::collection($lines),
            'order' => $orders[$holdId] ?? null,
        ]);

        return response()->json(['data' => $held->values()]);
    }

    /** Tahan keranjang aktif */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['label' => ['nullable', 'string', 'max:50']]);

        return response()->json(['data' => $this->carts->hold($request->user()->id, $validated['label'] ?? null)], 201);
    }

    /** Lanjutkan pesanan yang ditahan */
    public function resume(Request $request, string $holdId): Response
    {
        $this->carts->resume($request->user()->id, $holdId);

        return response()->noContent();
    }

    /** Hapus pesanan yang ditahan */
    public function destroy(Request $request, string $holdId): Response
    {
        $this->carts->clearHold($request->user()->id, $holdId);

        return response()->noContent();
    }
}
