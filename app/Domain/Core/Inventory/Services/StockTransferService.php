<?php

namespace App\Domain\Core\Inventory\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Inventory\Models\StockTransfer;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Transfer of stock between two outlets (ADR-0004, P5-03): draft -> in_transit (out mutation
 * at the source) -> completed (in mutation at the destination), or cancelled while still draft.
 */
class StockTransferService
{
    public function __construct(
        private readonly StockMutationService $stockMutationService,
        private readonly AuditLogService $auditLogService,
        private readonly CurrentOutlet $currentOutlet
    ) {}

    /** Outlets that $fromOutletId can send stock to. */
    public function destinations(?int $fromOutletId): Collection
    {
        return Outlet::query()->active()->whereKeyNot($fromOutletId)->orderBy('name')->get(['id', 'name']);
    }

    public function outletName(?int $outletId): ?string
    {
        return Outlet::query()->whereKey($outletId)->value('name');
    }

    public function assertAtSource(StockTransfer $stockTransfer): void
    {
        abort_if($this->currentOutlet->idOrDefault() !== $stockTransfer->from_outlet_id, 403, 'Anda harus berada di outlet asal untuk mengirim atau membatalkan transfer ini.');
    }

    public function assertAtDestination(StockTransfer $stockTransfer): void
    {
        abort_if($this->currentOutlet->idOrDefault() !== $stockTransfer->to_outlet_id, 403, 'Anda harus berada di outlet tujuan untuk menerima transfer ini.');
    }

    public function generateCode(): string
    {
        do {
            $code = 'TRF-'.now()->format('Ymd').'-'.Str::upper(Str::random(4));
        } while (StockTransfer::where('code', $code)->exists());

        return $code;
    }

    /** @param  array<int, array{product_id: int, qty: int}>  $items */
    public function create(int $fromOutletId, int $toOutletId, array $items, ?string $notes, int $userId): StockTransfer
    {
        if ($toOutletId === $fromOutletId) {
            throw ValidationException::withMessages(['to_outlet_id' => 'Outlet tujuan harus berbeda dari outlet asal.']);
        }

        if (! Outlet::query()->active()->whereKey($toOutletId)->exists()) {
            throw ValidationException::withMessages(['to_outlet_id' => 'Outlet tujuan tidak aktif.']);
        }

        return DB::transaction(function () use ($fromOutletId, $toOutletId, $items, $notes, $userId) {
            $transfer = StockTransfer::create([
                'code' => $this->generateCode(),
                'from_outlet_id' => $fromOutletId,
                'to_outlet_id' => $toOutletId,
                'status' => 'draft',
                'notes' => $notes,
                'created_by' => $userId,
            ]);

            foreach ($items as $item) {
                $transfer->items()->create([
                    'product_id' => $item['product_id'],
                    'qty' => $item['qty'],
                ]);
            }

            $this->auditLogService->log(
                event: 'stock_transfer.created',
                module: 'stock',
                auditable: $transfer,
                description: 'Transfer stok '.$transfer->code.' dibuat.',
                after: [
                    'code' => $transfer->code,
                    'from_outlet_id' => $fromOutletId,
                    'to_outlet_id' => $toOutletId,
                    'total_items' => count($items),
                ],
                meta: ['stock_transfer_id' => $transfer->id],
            );

            return $transfer;
        });
    }

    public function send(StockTransfer $stockTransfer, int $userId): StockTransfer
    {
        return DB::transaction(function () use ($stockTransfer, $userId) {
            $this->lockInStatus($stockTransfer, 'draft', 'Transfer yang sudah dikirim atau dibatalkan tidak bisa dikirim ulang.');
            $stockTransfer->load('items.product');

            // A product may be on more than one line; its lines must fit together.
            foreach ($stockTransfer->items->groupBy('product_id') as $lines) {
                $product = $lines->first()->product;
                $available = $product->stockAt($stockTransfer->from_outlet_id);
                $requested = (int) $lines->sum('qty');

                if ($available < $requested) {
                    throw ValidationException::withMessages([
                        'items' => "Stok {$product->title} di outlet asal tidak cukup ({$available} tersedia, {$requested} diminta).",
                    ]);
                }
            }

            foreach ($stockTransfer->items as $item) {
                $this->stockMutationService->recordStockTransferOut($item->product, $stockTransfer, (int) $item->qty, $userId);
            }

            $stockTransfer->update([
                'status' => 'in_transit',
                'sent_by' => $userId,
                'sent_at' => now(),
            ]);

            $this->auditLogService->log(
                event: 'stock_transfer.sent',
                module: 'stock',
                auditable: $stockTransfer,
                description: 'Transfer stok '.$stockTransfer->code.' dikirim.',
                before: ['status' => 'draft'],
                after: ['status' => 'in_transit'],
                meta: ['stock_transfer_id' => $stockTransfer->id, 'code' => $stockTransfer->code],
            );

            return $stockTransfer;
        });
    }

    public function receive(StockTransfer $stockTransfer, int $userId): StockTransfer
    {
        return DB::transaction(function () use ($stockTransfer, $userId) {
            $this->lockInStatus($stockTransfer, 'in_transit', 'Transfer harus berstatus dalam perjalanan untuk bisa diterima.');
            $stockTransfer->load('items.product');

            foreach ($stockTransfer->items as $item) {
                $this->stockMutationService->recordStockTransferIn($item->product, $stockTransfer, (int) $item->qty, $userId);
            }

            $stockTransfer->update([
                'status' => 'completed',
                'received_by' => $userId,
                'received_at' => now(),
            ]);

            $this->auditLogService->log(
                event: 'stock_transfer.received',
                module: 'stock',
                auditable: $stockTransfer,
                description: 'Transfer stok '.$stockTransfer->code.' diterima.',
                before: ['status' => 'in_transit'],
                after: ['status' => 'completed'],
                meta: ['stock_transfer_id' => $stockTransfer->id, 'code' => $stockTransfer->code],
            );

            return $stockTransfer;
        });
    }

    public function cancel(StockTransfer $stockTransfer, int $userId): StockTransfer
    {
        return DB::transaction(function () use ($stockTransfer, $userId) {
            $this->lockInStatus($stockTransfer, 'draft', 'Hanya transfer berstatus draft yang bisa dibatalkan.');

            $stockTransfer->update([
                'status' => 'cancelled',
                'cancelled_by' => $userId,
                'cancelled_at' => now(),
            ]);

            $this->auditLogService->log(
                event: 'stock_transfer.cancelled',
                module: 'stock',
                auditable: $stockTransfer,
                description: 'Transfer stok '.$stockTransfer->code.' dibatalkan.',
                before: ['status' => 'draft'],
                after: ['status' => 'cancelled'],
                meta: ['stock_transfer_id' => $stockTransfer->id, 'code' => $stockTransfer->code],
            );

            return $stockTransfer;
        });
    }

    /** Locks the transfer, so a double click cannot move the stock twice. */
    private function lockInStatus(StockTransfer $stockTransfer, string $expected, string $message): void
    {
        StockTransfer::query()->whereKey($stockTransfer->id)->lockForUpdate()->firstOrFail();

        if ($stockTransfer->refresh()->status !== $expected) {
            throw ValidationException::withMessages(['stock_transfer' => $message]);
        }
    }
}
