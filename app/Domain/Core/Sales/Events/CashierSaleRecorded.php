<?php

namespace App\Domain\Core\Sales\Events;

use App\Domain\Core\Sales\Models\Transaction;

/**
 * A cashier checkout wrote its sale (P7-07.3), whatever the payment method or status. Fired inside
 * the checkout's database transaction: a listener that fails undoes the whole sale, so listeners
 * must be synchronous and must not call outside services. For "has been paid" use TransactionPaid.
 */
class CashierSaleRecorded
{
    public function __construct(public readonly Transaction $transaction) {}
}
