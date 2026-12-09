<?php

namespace App\Domain\Core\Sales\Jobs;

use App\Domain\Core\Sales\Models\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CommitTransactionStockJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public Transaction $transaction;

    public function __construct(Transaction $transaction)
    {
        $this->transaction = $transaction;
    }

    public function handle(): void
    {
        $transaction = $this->transaction->fresh('details.product');

        if (! $transaction || $transaction->stock_committed) {
            return;
        }

        foreach ($transaction->details as $detail) {
            $product = $detail->product;
            if ($product && isset($detail->qty)) {
                // Decrement stock with minimal checks; production should be more robust
                $product->decrement('stock', (int) $detail->qty);
            }
        }

        // Not mass-assignable on purpose; forceFill so the idempotency guard is really persisted (POS-005).
        $transaction->forceFill(['stock_committed' => true])->save();
    }
}
