<?php

namespace App\Domain\Core\Sales\Jobs;

use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Services\SaleStockService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class CommitTransactionStockJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public Transaction $transaction;

    public function __construct(Transaction $transaction)
    {
        $this->transaction = $transaction;
    }

    public function handle(SaleStockService $saleStockService): void
    {
        DB::transaction(function () use ($saleStockService) {
            // Row lock: duplicate or concurrent webhook deliveries serialize here and the second one sees the flag.
            $transaction = Transaction::query()->lockForUpdate()->find($this->transaction->id);

            if (! $transaction || $transaction->stock_committed) {
                return;
            }

            $saleStockService->commit($transaction);

            // Not mass-assignable on purpose; forceFill so the idempotency guard is really persisted (POS-005).
            $transaction->forceFill(['stock_committed' => true])->save();
        });
    }
}
