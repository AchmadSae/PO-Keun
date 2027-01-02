<?php

namespace App\Domain\Core\Sales\Services;

use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Models\TransactionDetail;
use App\Domain\Shared\Sales\LineExtras;
use App\Domain\Shared\Sales\OrderContext;
use Illuminate\Support\Collection;

/** Puts the modifiers, notes, order type, table and queue number of sales on the models (P7-07.2), for responses and receipts. */
class SoldExtras
{
    public function __construct(
        private readonly LineExtras $lineExtras,
        private readonly OrderContext $orderContext
    ) {}

    /** @param Collection<int, Transaction> $transactions with `details` loaded */
    public function load(Collection $transactions): void
    {
        $extras = $this->lineExtras->forSoldLines($transactions->flatMap(fn (Transaction $transaction) => $transaction->details->modelKeys())->all());
        $orders = $this->orderContext->forSales($transactions->pluck('id')->all());
        $queueNumbers = $this->orderContext->queueNumbers($transactions->pluck('id')->all());

        foreach ($transactions as $transaction) {
            $transaction->setAttribute('order', $orders[$transaction->id] ?? null);
            $transaction->setAttribute('queue_number', $queueNumbers[$transaction->id] ?? null);
            $transaction->details->each(fn (TransactionDetail $detail) => $detail->setAttribute('extras', $extras[$detail->id]));
        }
    }
}
