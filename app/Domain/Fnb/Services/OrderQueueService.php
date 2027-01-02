<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Gives an order its place in the outlet's queue: one numbering for QR and cashier orders (P7-07.3). */
class OrderQueueService
{
    public function __construct(private readonly QueueNumberFormatter $formatter) {}

    /**
     * Call it inside the order's database transaction, as its last database work.
     *
     * The outlet row is locked until that transaction ends, so two orders never get the same number
     * and a rolled back order leaves no gap. `FOR NO KEY UPDATE`, because the caller's own inserts
     * already hold a foreign key lock on the outlet: unlike `FOR UPDATE` it does not conflict with
     * those, so two orders cannot deadlock on it. Being last keeps the lock short, and keeps the
     * order "stock rows, then outlet" the same for everyone.
     *
     * P4-06: a pre-order gets its number now too; it carries a future pickup_at that keeps it off
     * the screens until then (FnbOrderQueue::scopeVisibleToKitchen).
     */
    public function enqueue(Transaction $transaction, ?Carbon $pickupAt = null): FnbOrderQueue
    {
        $outletId = (int) $transaction->outlet_id;
        DB::table('outlets')->where('id', $outletId)->lock('for no key update')->first();

        // P4-04: the day the queue resets on is the tenant's own calendar day, not the server's.
        $today = now(tenant('timezone') ?: config('app.timezone'))->toDateString();
        $next = (int) FnbOrderQueue::withoutOutletScope()
            ->where('outlet_id', $outletId)
            ->whereDate('queue_date', $today)
            ->max('queue_number') + 1;

        return FnbOrderQueue::create([
            'transaction_id' => $transaction->id,
            'outlet_id' => $outletId,
            'queue_date' => $today,
            'queue_number' => $next,
            'status' => 'queued',
            'pickup_at' => $pickupAt,
        ]);
    }

    /**
     * @param  array<int, int>  $transactionIds
     * @return array<int, string> transaction id => number as the customer sees it ("INV-001")
     */
    public function numbersFor(array $transactionIds): array
    {
        return FnbOrderQueue::query()
            ->whereIn('transaction_id', $transactionIds)
            ->pluck('queue_number', 'transaction_id')
            ->map(fn ($number) => $this->formatter->format((int) $number))
            ->all();
    }
}
