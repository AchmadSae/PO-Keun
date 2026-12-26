<?php

namespace App\Domain\Platform\Billing;

use App\Domain\Platform\Models\BillingWebhookEvent;
use App\Domain\Platform\Models\SubscriptionInvoice;
use Illuminate\Support\Collection;

/**
 * Cross-checks invoices against the provider notifications we stored (P6-02). Read-only, central DB only.
 * Each finding is ['type', 'severity' (error|info), 'reference', 'detail']. Errors need a human.
 *
 *   problem_event          a verified notification could not be applied (unknown invoice, wrong amount,
 *                          void invoice, reused provider reference)
 *   paid_without_event     an invoice claims a provider reference but no paid notification backs it
 *   applied_but_not_paid   a notification says "applied" but its invoice is not paid
 *   paid_event_unapplied   a paid notification for an invoice that is still open, with a matching amount
 *   manual_payment (info)  paid invoice with an amount, no provider reference: settled by hand
 *   redelivered (info)     a notification delivered more than once (handled once)
 */
class BillingReconciler
{
    /** @return Collection<int, array{type: string, severity: string, reference: string, detail: string}> */
    public function findings(): Collection
    {
        $findings = collect();

        BillingWebhookEvent::query()->whereIn('outcome', BillingWebhookEvent::PROBLEM_OUTCOMES)->orderBy('id')->each(
            fn (BillingWebhookEvent $event) => $findings->push($this->finding('problem_event', 'error', $event->invoice_number ?? $event->event_id,
                "{$event->provider} {$event->provider_status} ({$event->event_id}): {$event->outcome}, amount ".($event->amount ?? 'n/a'))),
        );

        BillingWebhookEvent::query()->where('outcome', BillingWebhookEvent::OUTCOME_APPLIED)->with('invoice')->orderBy('id')->each(function (BillingWebhookEvent $event) use ($findings) {
            if ($event->invoice?->status !== SubscriptionInvoice::STATUS_PAID) {
                $findings->push($this->finding('applied_but_not_paid', 'error', $event->invoice_number ?? $event->event_id, "event {$event->event_id} was applied but the invoice is ".($event->invoice?->status ?? 'missing')));
            }
        });

        SubscriptionInvoice::query()->where('status', SubscriptionInvoice::STATUS_PAID)->where('amount', '>', 0)->orderBy('id')->each(function (SubscriptionInvoice $invoice) use ($findings) {
            if ($invoice->provider_ref === null) {
                $findings->push($this->finding('manual_payment', 'info', $invoice->number, "paid by hand on {$invoice->paid_at?->toDateTimeString()}, amount {$invoice->amount}"));

                return;
            }

            $backed = BillingWebhookEvent::query()
                ->where('subscription_invoice_id', $invoice->id)
                ->where('normalized_status', 'paid')
                ->whereIn('outcome', [BillingWebhookEvent::OUTCOME_APPLIED, BillingWebhookEvent::OUTCOME_ALREADY_PAID])
                ->exists();

            if (! $backed) {
                $findings->push($this->finding('paid_without_event', 'error', $invoice->number, "paid with reference {$invoice->provider_ref} but no paid notification was stored"));
            }
        });

        // An open invoice that a provider says was paid for the right amount: the webhook did not settle it.
        SubscriptionInvoice::query()->where('status', SubscriptionInvoice::STATUS_OPEN)->orderBy('id')->each(function (SubscriptionInvoice $invoice) use ($findings) {
            $unapplied = BillingWebhookEvent::query()
                ->where('invoice_number', $invoice->number)
                ->where('normalized_status', 'paid')
                ->where('amount', $invoice->amount)
                ->whereNotIn('outcome', BillingWebhookEvent::PROBLEM_OUTCOMES)
                ->exists();

            if ($unapplied) {
                $findings->push($this->finding('paid_event_unapplied', 'error', $invoice->number, 'a matching paid notification exists but the invoice is still open'));
            }
        });

        BillingWebhookEvent::query()->where('received_count', '>', 1)->orderBy('id')->each(
            fn (BillingWebhookEvent $event) => $findings->push($this->finding('redelivered', 'info', $event->invoice_number ?? $event->event_id, "{$event->provider} event {$event->event_id} delivered {$event->received_count} times, handled once")),
        );

        return $findings->values();
    }

    private function finding(string $type, string $severity, string $reference, string $detail): array
    {
        return compact('type', 'severity', 'reference', 'detail');
    }
}
