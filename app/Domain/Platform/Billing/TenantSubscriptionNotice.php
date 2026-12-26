<?php

namespace App\Domain\Platform\Billing;

use App\Domain\Platform\Capabilities\CapabilityResolver;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\SubscriptionInvoice;
use Illuminate\Support\Carbon;

/**
 * What the current tenant's users are told about their subscription (P6-03). Read-only, central DB.
 *
 *   past_due / grace  full access, with a warning and the date the service will be suspended
 *   anything that grants nothing (suspended, cancelled, expired, no subscription)  gated by
 *   EnsureSubscriptionGrants and explained on the subscription page
 */
class TenantSubscriptionNotice
{
    /**
     * @return array{status: string, grants: bool, suspends_at: ?string, invoice: ?array{number: string, amount: int, due_at: ?string}}
     */
    public function current(): array
    {
        $tenant = tenant();

        $subscription = $tenant
            ? Subscription::query()->where('tenant_id', $tenant->getTenantKey())->whereIn('status', CapabilityResolver::GRANTING_STATUSES)->latest('id')->first()
                ?? Subscription::query()->where('tenant_id', $tenant->getTenantKey())->latest('id')->first()
            : null;

        if (! $subscription) {
            return ['status' => 'none', 'grants' => false, 'suspends_at' => null, 'invoice' => null];
        }

        $invoice = $subscription->invoices()->where('status', SubscriptionInvoice::STATUS_OPEN)->orderBy('due_at')->orderBy('id')->first();

        return [
            'status' => $subscription->status,
            'grants' => in_array($subscription->status, CapabilityResolver::GRANTING_STATUSES, true),
            'suspends_at' => $this->suspendsAt($subscription, $invoice)?->toIso8601String(),
            'invoice' => $invoice ? [
                'number' => $invoice->number,
                'amount' => $invoice->amount,
                'due_at' => $invoice->due_at?->toIso8601String(),
            ] : null,
        ];
    }

    /** The warning banner payload, or null while there is nothing to warn about. */
    public function warning(): ?array
    {
        $notice = $this->current();

        return in_array($notice['status'], [Subscription::STATUS_PAST_DUE, Subscription::STATUS_GRACE], true) ? $notice : null;
    }

    private function suspendsAt(Subscription $subscription, ?SubscriptionInvoice $invoice): ?Carbon
    {
        return match ($subscription->status) {
            Subscription::STATUS_GRACE => $subscription->grace_ends_at,
            Subscription::STATUS_PAST_DUE => $invoice?->due_at
                ?->copy()
                ->addDays((int) config('subscription.past_due_days') + (int) config('subscription.grace_days')),
            default => null,
        };
    }
}
