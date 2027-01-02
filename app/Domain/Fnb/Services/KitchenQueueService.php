<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\FnbTransactionDetailNote;
use App\Domain\Fnb\Models\FnbTransactionSnapshot;
use App\Domain\Fnb\Models\TransactionDetailModifier;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Kitchen screen (P4-05): F&B orders to prepare at the active outlet, oldest first, with the
 * status transitions a kitchen user may make on them. fnb_order_queues.status is the single
 * source of truth (the legacy per-item transaction_details.kitchen_status column is gone,
 * see the 2026_12_21_000002 migration) — so a status change here is also what the public
 * queue display (P4-04) and order-status page (P4-03) read.
 */
class KitchenQueueService
{
    private const TRANSITIONS = [
        'queued' => ['preparing', 'cancelled'],
        'preparing' => ['ready', 'cancelled'],
        'ready' => ['served', 'cancelled'],
        'served' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly QueueNumberFormatter $formatter,
        private readonly AuditLogService $auditLogService
    ) {}

    /**
     * @return Collection<int, array<string, mixed>> orders still being worked on, oldest first
     *
     * @scramble-return list<array{
     *     id: int, queue_number: string, status: 'queued'|'preparing'|'ready', invoice: string, origin: 'cashier'|'qr',
     *     order_type: 'dine_in'|'takeaway'|null, table: array{id: int|null, name: string}|null, created_at: string,
     *     items: list<array{product_title: string|null, qty: int, note: string|null, modifiers: list<array{group_name: string, modifier_name: string, qty: int}>}>,
     * }>
     */
    public function forOutlet(int $outletId): Collection
    {
        $queues = FnbOrderQueue::query()
            ->where('outlet_id', $outletId)
            ->whereIn('status', ['queued', 'preparing', 'ready'])
            ->visibleToKitchen()
            ->with('transaction.details.product:id,title')
            // Numbers start again every day, and a transfer can be confirmed the next day.
            ->orderBy('queue_date')
            ->orderBy('queue_number')
            ->get();

        $detailIds = $queues->flatMap(fn (FnbOrderQueue $queue) => $queue->transaction->details->pluck('id'));
        $modifiersByDetail = TransactionDetailModifier::query()
            ->whereIn('transaction_detail_id', $detailIds)
            ->get()
            ->groupBy('transaction_detail_id');
        $notes = FnbTransactionDetailNote::query()->whereIn('transaction_detail_id', $detailIds)->pluck('note', 'transaction_detail_id');
        $snapshots = FnbTransactionSnapshot::query()->whereIn('transaction_id', $queues->pluck('transaction_id'))->get()->keyBy('transaction_id');

        return $queues->map(fn (FnbOrderQueue $queue) => $this->present($queue, $snapshots->get($queue->transaction_id), $modifiersByDetail, $notes))->values();
    }

    public function transition(FnbOrderQueue $queue, string $status): FnbOrderQueue
    {
        $allowed = self::TRANSITIONS[$queue->status] ?? [];

        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Status tidak bisa diubah dari \"{$queue->status}\" ke \"{$status}\".",
            ]);
        }

        $before = $queue->status;
        $queue->update(['status' => $status]);

        $this->auditLogService->log(
            event: 'fnb_order_queue.status_changed',
            module: 'kitchen',
            auditable: $queue,
            description: "Status pesanan diubah dari \"{$before}\" ke \"{$status}\".",
            before: ['status' => $before],
            after: ['status' => $status]
        );

        return $queue;
    }

    /**
     * @param  Collection<int, Collection>  $modifiersByDetail
     * @param  Collection<int, string>  $notes  by transaction detail id
     */
    private function present(FnbOrderQueue $queue, ?FnbTransactionSnapshot $snapshot, Collection $modifiersByDetail, Collection $notes): array
    {
        $transaction = $queue->transaction;

        return [
            'id' => $queue->id,
            'queue_number' => $this->formatter->format($queue->queue_number),
            'status' => $queue->status,
            'invoice' => $transaction->invoice,
            'origin' => $transaction->origin === 'qr' ? 'qr' : 'cashier',
            // Only chosen by the cashier; a QR order has its table but no order type.
            'order_type' => $snapshot?->order_type,
            'table' => $snapshot?->table_name !== null ? ['id' => $snapshot->table_id, 'name' => $snapshot->table_name] : null,
            'created_at' => $transaction->created_at,
            'items' => $transaction->details->map(fn ($detail) => [
                'product_title' => $detail->product_title ?? $detail->product?->title,
                'qty' => (int) $detail->qty,
                'note' => $notes->get($detail->id),
                'modifiers' => ($modifiersByDetail->get($detail->id) ?? collect())->map(fn ($modifier) => [
                    'group_name' => $modifier->group_name,
                    'modifier_name' => $modifier->modifier_name,
                    'qty' => (int) $modifier->qty,
                ])->values(),
            ])->values(),
        ];
    }
}
