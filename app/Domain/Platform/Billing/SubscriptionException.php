<?php

namespace App\Domain\Platform\Billing;

use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\SubscriptionInvoice;
use RuntimeException;

class SubscriptionException extends RuntimeException
{
    public static function invalidTransition(Subscription $subscription, string $to): self
    {
        return new self("Subscription #{$subscription->id} cannot go from '{$subscription->status}' to '{$to}'.");
    }

    public static function invoiceNotPayable(SubscriptionInvoice $invoice): self
    {
        return new self("Invoice {$invoice->number} is '{$invoice->status}' and cannot be paid.");
    }
}
