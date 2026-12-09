<?php

namespace App\Providers;

use App\Domain\Core\Sales\Events\TransactionPaid;
use App\Domain\Core\Sales\Listeners\CommitTransactionStock;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        TransactionPaid::class => [
            CommitTransactionStock::class,
        ],
    ];

    public function boot(): void
    {
        // boot if needed
    }
}
