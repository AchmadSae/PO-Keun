<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\TransactionDetailModifier;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Kitchen screen (P4-05): paid F&B orders for the active outlet, oldest first, with the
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
     *     id: int, queue_number: string, status: 'queued'|'preparing'|'ready', invoice: string, created_at: string,
     *     items: list<array{product_title: string|null, qty: int, modifiers: list<array{group_name: string, modifier_name: string, qty: int}>}>,
     * }>
     */
    public function forOutlet(int $outletId): Collection
    {
        $queues = FnbOrderQueue::query()
            ->where('outlet_id', $outletId)
            ->whereIn('status', ['queued', 'preparing', 'ready'])
            // P4-06: a pre-order stays off the kitchen screen until its pickup time arrives.
            ->where(fn ($query) => $query->whereNull('pickup_at')->orWhere('pickup_at', '<=', now()))
            ->whereHas('transaction', fn ($query) => $query->where('payment_status', 'paid'))
            ->with('transaction.details.product:id,title')
            ->oldest('queue_number')
            ->get();

        $detailIds = $queues->flatMap(fn (FnbOrderQueue $queue) => $queue->transaction->details->pluck('id'));
        $modifiersByDetail = TransactionDetailModifier::query()
            ->whereIn('transaction_detail_id', $detailIds)
            ->get()
            ->groupBy('transaction_detail_id');

        return $queues->map(fn (FnbOrderQueue $queue) => $this->present($queue, $modifiersByDetail))->values();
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

    /** @param Collection<int, Collection> $modifiersByDetail */
    private function present(FnbOrderQueue $queue, Collection $modifiersByDetail): array
    {
        $transaction = $queue->transaction;

        return [
            'id' => $queue->id,
            'queue_number' => $this->formatter->format($queue->queue_number),
            'status' => $queue->status,
            'invoice' => $transaction->invoice,
            'created_at' => $transaction->created_at,
            'items' => $transaction->details->map(fn ($detail) => [
                'product_title' => $detail->product_title ?? $detail->product?->title,
                'qty' => (int) $detail->qty,
                'modifiers' => ($modifiersByDetail->get($detail->id) ?? collect())->map(fn ($modifier) => [
                    'group_name' => $modifier->group_name,
                    'modifier_name' => $modifier->modifier_name,
                    'qty' => (int) $modifier->qty,
                ])->values(),
            ])->values(),
        ];
    }
}
