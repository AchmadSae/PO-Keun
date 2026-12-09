<?php

namespace App\Domain\Core\Sales\Listeners;

use App\Domain\Core\Sales\Events\TransactionPaid;
use App\Domain\Core\Sales\Jobs\CommitTransactionStockJob;

class CommitTransactionStock
{
    public function handle(TransactionPaid $event): void
    {
        // Dispatch async job to commit stock and related tasks
        CommitTransactionStockJob::dispatch($event->transaction);
    }
}
