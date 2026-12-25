<?php

namespace App\Domain\Platform\Billing;

use App\Domain\Platform\Models\BillingWebhookEvent;
use App\Domain\Platform\Models\SubscriptionInvoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Applies a verified billing notification exactly once (P6-02).
 *
 * Idempotency has two layers. The unique (provider, event_id) row makes a repeated delivery a no-op
 * (it only bumps received_count). Below that, a different event for an invoice that is already paid
 * (Midtrans sends both capture and settlement) settles nothing a second time, because
 * SubscriptionLifecycle::markInvoicePaid is idempotent. The event row and the state change commit
 * together: if anything throws, nothing is stored and the provider's retry runs it again.
 *
 * Pending and failed notifications are recorded but never change an invoice, so a late "expired"
 * cannot undo a payment.
 */
class BillingWebhookProcessor
{
    public function __construct(private readonly SubscriptionLifecycle $lifecycle) {}

    /** @return array{event: BillingWebhookEvent, duplicate: bool} */
    public function process(BillingNotification $notification): array
    {
        return BillingWebhookEvent::query()->getConnection()->transaction(function () use ($notification) {
            $inserted = BillingWebhookEvent::query()->insertOrIgnore([
                'provider' => $notification->provider,
                'event_id' => $notification->eventId,
                'invoice_number' => $notification->invoiceNumber,
                'provider_status' => $notification->providerStatus,
                'normalized_status' => $notification->status,
                'amount' => $notification->amount,
                'outcome' => BillingWebhookEvent::OUTCOME_IGNORED,
                'received_count' => 1,
                'payload' => json_encode($notification->payload, JSON_THROW_ON_ERROR),
                'received_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $event = BillingWebhookEvent::query()
                ->where('provider', $notification->provider)
                ->where('event_id', $notification->eventId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($inserted === 0) {
                $event->increment('received_count');

                return ['event' => $event, 'duplicate' => true];
            }

            $this->apply($event, $notification);

            return ['event' => $event, 'duplicate' => false];
        });
    }

    private function apply(BillingWebhookEvent $event, BillingNotification $notification): void
    {
        $invoice = SubscriptionInvoice::query()->where('number', $notification->invoiceNumber)->first();

        if (! $invoice) {
            $this->finish($event, BillingWebhookEvent::OUTCOME_INVOICE_NOT_FOUND, null);

            return;
        }

        if ($notification->status !== 'paid') {
            $this->finish($event, BillingWebhookEvent::OUTCOME_IGNORED, $invoice);

            return;
        }

        if ($invoice->status === SubscriptionInvoice::STATUS_PAID) {
            $this->finish($event, BillingWebhookEvent::OUTCOME_ALREADY_PAID, $invoice);

            return;
        }

        if ($notification->amount !== $invoice->amount) {
            $this->finish($event, BillingWebhookEvent::OUTCOME_AMOUNT_MISMATCH, $invoice);

            return;
        }

        $reference = $notification->providerRef;

        if ($reference !== null && SubscriptionInvoice::query()->where('provider_ref', $reference)->whereKeyNot($invoice->id)->exists()) {
            $this->finish($event, BillingWebhookEvent::OUTCOME_REFERENCE_CONFLICT, $invoice);

            return;
        }

        try {
            $this->lifecycle->markInvoicePaid($invoice, Carbon::now(), $reference);
        } catch (SubscriptionException) {
            $this->finish($event, BillingWebhookEvent::OUTCOME_INVOICE_NOT_PAYABLE, $invoice);

            return;
        }

        $this->finish($event, BillingWebhookEvent::OUTCOME_APPLIED, $invoice);
    }

    private function finish(BillingWebhookEvent $event, string $outcome, ?SubscriptionInvoice $invoice): void
    {
        $event->forceFill(['outcome' => $outcome, 'subscription_invoice_id' => $invoice?->id])->save();

        if (in_array($outcome, BillingWebhookEvent::PROBLEM_OUTCOMES, true)) {
            Log::warning('Billing webhook needs attention', [
                'provider' => $event->provider,
                'event_id' => $event->event_id,
                'invoice' => $event->invoice_number,
                'outcome' => $outcome,
                'error_category' => $outcome,
            ]);
        }
    }
}
