<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use App\Support\Bootstrap\Notifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    public function __construct(
        private readonly Notifications $notifications,
        private readonly CurrentOutlet $currentOutlet
    ) {}

    /** Notifikasi stok habis, piutang dan hutang jatuh tempo */
    public function index(Request $request): JsonResponse
    {
        $outletId = $this->currentOutlet->id();
        $due = fn ($item, string $reference) => [
            'id' => $item->id,
            'reference' => $reference,
            'due_date' => $item->due_date?->toDateString(),
            'remaining' => (int) max(0, ($item->total ?? 0) - ($item->paid ?? 0)),
            'status' => $item->status,
            'aging_bucket' => $item->aging_bucket,
        ];

        return response()->json(['data' => [
            /** @var list<array{product_id: int, title: string, stock: int, updated_at: string|null}> */
            'low_stock' => $this->notifications->lowStock($request->user()->id, $outletId)->map(fn ($product) => [
                'product_id' => $product->id,
                'title' => $product->title,
                'stock' => (int) ($outletId === null ? $product->stock : $product->outlet_stock),
                'updated_at' => $product->updated_at?->toIso8601String(),
            ])->values(),
            /** @var list<array{id: int, reference: string, due_date: string|null, remaining: int, status: string, aging_bucket: string}> */
            'receivables' => $this->notifications->dueReceivables()->map(fn ($item) => $due($item, (string) $item->invoice))->values(),
            /** @var list<array{id: int, reference: string, due_date: string|null, remaining: int, status: string, aging_bucket: string}> */
            'payables' => $this->notifications->duePayables()->map(fn ($item) => $due($item, (string) $item->document_number))->values(),
        ]]);
    }

    /** Tandai satu notifikasi stok sudah dibaca */
    public function readLowStock(Request $request): Response
    {
        $validated = $request->validate(['product_id' => ['required', 'integer', 'exists:products,id']]);

        $this->notifications->markLowStockRead($request->user()->id, (int) $validated['product_id']);

        return response()->noContent();
    }

    /** Tandai semua notifikasi stok sudah dibaca */
    public function readAllLowStock(Request $request): Response
    {
        $this->notifications->markAllLowStockRead($request->user()->id, $this->currentOutlet->id());

        return response()->noContent();
    }
}
