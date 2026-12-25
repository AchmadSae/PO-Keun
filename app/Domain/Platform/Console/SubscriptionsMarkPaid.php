<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Billing\SubscriptionException;
use App\Domain\Platform\Billing\SubscriptionLifecycle;
use App\Domain\Platform\Models\SubscriptionInvoice;
use Illuminate\Console\Command;

/**
 * Settle a subscription invoice by hand until the billing webhook exists (P6-02).
 * Paying a suspended subscription reactivates it.
 */
class SubscriptionsMarkPaid extends Command
{
    protected $signature = 'subscriptions:mark-paid {number : Invoice number, e.g. INV-20270101-1-001} {--provider-ref= : Provider reference to keep on the invoice}';

    protected $description = 'Mark a subscription invoice as paid (reactivates a suspended subscription)';

    public function handle(SubscriptionLifecycle $lifecycle): int
    {
        $invoice = SubscriptionInvoice::query()->where('number', $this->argument('number'))->first();

        if (! $invoice) {
            $this->error('Invoice not found.');

            return self::FAILURE;
        }

        try {
            $invoice = $lifecycle->markInvoicePaid($invoice, providerRef: $this->option('provider-ref') ?: null);
        } catch (SubscriptionException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("[{$invoice->tenant_id}] {$invoice->number} is {$invoice->status}; subscription is {$invoice->subscription()->value('status')}.");

        return self::SUCCESS;
    }
}
