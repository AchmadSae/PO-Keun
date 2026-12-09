<?php

namespace App\Domain\Core\Sales\Events;

use App\Domain\Core\Sales\Models\Transaction;
use Illuminate\Queue\SerializesModels;

class TransactionPaid
{
    use SerializesModels;

    public Transaction $transaction;

    public function __construct(Transaction $transaction)
    {
        $this->transaction = $transaction;
    }
}
