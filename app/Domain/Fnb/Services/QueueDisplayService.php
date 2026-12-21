<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Fnb\Models\FnbOrderQueue;

/**
 * The outlet's public queue screen (P4-04): orders the customer already paid for, bucketed
 * into "being prepared" and "ready to collect". A pending or failed order never appears;
 * kitchen status transitions beyond "queued"/"preparing"/"ready" are a later phase (KDS).
 */
class QueueDisplayService
{
    public function __construct(private readonly QueueNumberFormatter $formatter) {}

    /** @return array{processing: array<int, string>, ready: array<int, string>} */
    public function present(int $outletId): array
    {
        $today = now(tenant('timezone') ?: config('app.timezone'))->toDateString();

        $queues = FnbOrderQueue::query()
            ->where('outlet_id', $outletId)
            ->whereDate('queue_date', $today)
            ->whereIn('status', ['queued', 'preparing', 'ready'])
            // P4-06: a pre-order stays off the screen until its pickup time arrives.
            ->where(fn ($query) => $query->whereNull('pickup_at')->orWhere('pickup_at', '<=', now()))
            ->whereHas('transaction', fn ($query) => $query->where('payment_status', 'paid'))
            ->orderBy('queue_number')
            ->get();

        return [
            'processing' => $queues->whereIn('status', ['queued', 'preparing'])
                ->values()->map(fn (FnbOrderQueue $queue) => $this->formatter->format($queue->queue_number))->all(),
            'ready' => $queues->where('status', 'ready')
                ->values()->map(fn (FnbOrderQueue $queue) => $this->formatter->format($queue->queue_number))->all(),
        ];
    }
}
