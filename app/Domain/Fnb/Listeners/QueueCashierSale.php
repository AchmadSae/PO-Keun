<?php

namespace App\Domain\Fnb\Listeners;

use App\Domain\Core\Sales\Events\CashierSaleRecorded;
use App\Domain\Fnb\Services\OrderQueueService;
use App\Domain\Shared\Capabilities\CapabilityChecker;

/** Puts a cashier sale of an F&B outlet in the kitchen queue (P7-07.3). Synchronous, see the event. */
class QueueCashierSale
{
    public function __construct(
        private readonly CapabilityChecker $capabilities,
        private readonly OrderQueueService $queue
    ) {}

    public function handle(CashierSaleRecorded $event): void
    {
        if ($this->capabilities->allows('fnb.queue.manage')) {
            $this->queue->enqueue($event->transaction);
        }
    }
}
