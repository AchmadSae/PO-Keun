<?php

namespace App\Domain\Platform\Billing;

use App\Domain\Platform\Models\PlatformAuditEvent;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\SubscriptionInvoice;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Subscription state machine and invoicing (P6-01), central database only.
 *
 *   trialing --trial ends, invoice unpaid--> past_due --past_due_days--> grace --grace_days--> suspended
 *   active   --period ends, invoice unpaid--> past_due
 *   past_due | grace | suspended --invoice paid--> active   (from suspended this is a reactivation)
 *
 * A plan that costs 0 never waits for payment: its invoice is settled when issued.
 * Every method is safe to repeat: a second run changes nothing (the row is locked, the state is
 * re-read inside the lock, and a paid invoice is returned as is). Who may reach a status through
 * the web (webhooks) is P6-02; what a status allows is P6-03 (CapabilityResolver).
 */
class SubscriptionLifecycle
{
    /** Allowed moves. Anything else is a bug and throws. */
    public const TRANSITIONS = [
        Subscription::STATUS_TRIALING => [Subscription::STATUS_PAST_DUE, Subscription::STATUS_ACTIVE],
        Subscription::STATUS_ACTIVE => [Subscription::STATUS_PAST_DUE],
        Subscription::STATUS_PAST_DUE => [Subscription::STATUS_GRACE, Subscription::STATUS_ACTIVE],
        Subscription::STATUS_GRACE => [Subscription::STATUS_SUSPENDED, Subscription::STATUS_ACTIVE],
        Subscription::STATUS_SUSPENDED => [Subscription::STATUS_ACTIVE],
    ];

    /** Statuses the scheduler still has to look at. */
    public const ADVANCING_STATUSES = [
        Subscription::STATUS_TRIALING,
        Subscription::STATUS_ACTIVE,
        Subscription::STATUS_PAST_DUE,
        Subscription::STATUS_GRACE,
    ];

    public function __construct(private readonly CapabilityChecker $capabilities) {}

    /**
     * Move one subscription as far as the clock allows (a scheduler that missed days catches up in one call).
     *
     * @return string[] the statuses entered, in order; empty when nothing changed
     */
    public function advance(Subscription $subscription, ?CarbonInterface $now = null): array
    {
        $now = $now ? Carbon::instance($now) : Carbon::now();

        return $this->locked($subscription, function (Subscription $locked) use ($now) {
            $entered = [];

            // Bounded: the chain trialing -> past_due -> grace -> suspended is the longest.
            for ($step = 0; $step < 4; $step++) {
                $next = $this->step($locked, $now);

                if ($next === null) {
                    break;
                }

                $entered[] = $next;
            }

            return $entered;
        });
    }

    /**
     * Settle an invoice and (re)activate its subscription. Idempotent: a paid invoice is returned untouched.
     *
     * @throws SubscriptionException when the invoice is void or uncollectible
     */
    public function markInvoicePaid(SubscriptionInvoice $invoice, ?CarbonInterface $paidAt = null, ?string $providerRef = null): SubscriptionInvoice
    {
        $paidAt = $paidAt ? Carbon::instance($paidAt) : Carbon::now();

        return $invoice->getConnection()->transaction(function () use ($invoice, $paidAt, $providerRef) {
            $subscription = Subscription::query()->whereKey($invoice->subscription_id)->lockForUpdate()->firstOrFail();
            $invoice = SubscriptionInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($invoice->status === SubscriptionInvoice::STATUS_PAID) {
                return $invoice;
            }

            if ($invoice->status !== SubscriptionInvoice::STATUS_OPEN) {
                throw SubscriptionException::invoiceNotPayable($invoice);
            }

            $this->settle($subscription, $invoice, $paidAt, $providerRef);

            return $invoice;
        });
    }

    /** One transition decided by the clock, or null when the subscription is where it should be. */
    private function step(Subscription $subscription, Carbon $now): ?string
    {
        switch ($subscription->status) {
            case Subscription::STATUS_TRIALING:
                return $this->due($subscription->trial_ends_at, $now) ? $this->bill($subscription, $subscription->trial_ends_at, $now) : null;

            case Subscription::STATUS_ACTIVE:
                return $this->due($subscription->current_period_end, $now) ? $this->bill($subscription, $subscription->current_period_end, $now) : null;

            case Subscription::STATUS_PAST_DUE:
                $invoice = $this->openInvoice($subscription);
                $graceStart = $invoice?->due_at?->copy()->addDays((int) config('subscription.past_due_days'));

                if (! $graceStart || $graceStart->gt($now)) {
                    return null;
                }

                $this->transition($subscription, Subscription::STATUS_GRACE, [
                    'grace_ends_at' => $graceStart->copy()->addDays((int) config('subscription.grace_days')),
                ], ['invoice' => $invoice->number]);

                return Subscription::STATUS_GRACE;

            case Subscription::STATUS_GRACE:
                if (! $this->due($subscription->grace_ends_at, $now)) {
                    return null;
                }

                $this->transition($subscription, Subscription::STATUS_SUSPENDED, [], ['invoice' => $this->openInvoice($subscription)?->number]);

                return Subscription::STATUS_SUSPENDED;
        }

        return null;
    }

    /** Issue the invoice of the period that starts at $periodStart. Returns the status entered. */
    private function bill(Subscription $subscription, CarbonInterface $periodStart, Carbon $now): ?string
    {
        // A period is never invoiced twice (a retried run, or a manual invoice already waiting).
        $invoice = $this->openInvoice($subscription) ?? $this->issueInvoice($subscription, Carbon::instance($periodStart));

        if ($invoice->amount <= 0) {
            $this->settle($subscription, $invoice, $now, null);

            return Subscription::STATUS_ACTIVE;
        }

        $this->transition($subscription, Subscription::STATUS_PAST_DUE, [], ['invoice' => $invoice->number]);

        return Subscription::STATUS_PAST_DUE;
    }

    private function issueInvoice(Subscription $subscription, Carbon $periodStart): SubscriptionInvoice
    {
        $plan = $subscription->plan;
        $periodEnd = $this->periodEnd($plan->interval, $periodStart);
        $sequence = $subscription->invoices()->count() + 1;

        $invoice = $subscription->invoices()->create([
            'tenant_id' => $subscription->tenant_id,
            'number' => sprintf('INV-%s-%d-%03d', $periodStart->format('Ymd'), $subscription->id, $sequence),
            'amount' => $plan->price,
            'currency' => 'IDR',
            'status' => SubscriptionInvoice::STATUS_OPEN,
            'due_at' => $periodStart,
            // History must not change when the plan does (SUB-001).
            'plan_snapshot' => [
                'plan' => $plan->only(['code', 'name', 'price', 'interval']),
                'period_start' => $periodStart->toIso8601String(),
                'period_end' => $periodEnd->toIso8601String(),
            ],
        ]);

        PlatformAuditEvent::record('subscription.invoice_issued', $subscription->tenant_id, [
            'subscription_id' => $subscription->id,
            'invoice' => $invoice->number,
            'amount' => $invoice->amount,
        ]);

        return $invoice;
    }

    /** Mark the invoice paid and put the subscription on the period it bought. Caller holds the locks. */
    private function settle(Subscription $subscription, SubscriptionInvoice $invoice, Carbon $paidAt, ?string $providerRef): void
    {
        $invoice->forceFill(array_filter([
            'status' => SubscriptionInvoice::STATUS_PAID,
            'paid_at' => $paidAt,
            'provider_ref' => $providerRef,
        ]))->save();

        $start = Carbon::parse($invoice->plan_snapshot['period_start']);
        $end = Carbon::parse($invoice->plan_snapshot['period_end']);

        // Paying after the bought period is over (a reactivation) starts a fresh period now.
        if ($end->lte($paidAt)) {
            $start = $paidAt->copy();
            $end = $this->periodEnd($invoice->plan_snapshot['plan']['interval'], $start);
        }

        $attributes = [
            'current_period_start' => $start,
            'current_period_end' => $end,
            'grace_ends_at' => null,
        ];

        if ($subscription->status === Subscription::STATUS_ACTIVE) {
            $subscription->forceFill($attributes)->save();
            $this->capabilities->forget();
            PlatformAuditEvent::record('subscription.renewed', $subscription->tenant_id, ['invoice' => $invoice->number]);

            return;
        }

        $event = match ($subscription->status) {
            Subscription::STATUS_SUSPENDED => 'reactivated',
            Subscription::STATUS_TRIALING => 'activated',
            default => 'recovered',
        };

        $this->transition($subscription, Subscription::STATUS_ACTIVE, $attributes, ['invoice' => $invoice->number], $event);
    }

    /** @param  array<string, mixed>  $attributes  columns written together with the status */
    private function transition(Subscription $subscription, string $to, array $attributes = [], array $context = [], ?string $event = null): void
    {
        if (! in_array($to, self::TRANSITIONS[$subscription->status] ?? [], true)) {
            throw SubscriptionException::invalidTransition($subscription, $to);
        }

        $from = $subscription->status;
        $subscription->forceFill([...$attributes, 'status' => $to])->save();

        // Statuses decide what a tenant may use: never serve a memoized answer from before this move.
        $this->capabilities->forget();

        PlatformAuditEvent::record('subscription.'.($event ?? $to), $subscription->tenant_id, [
            'subscription_id' => $subscription->id,
            'from' => $from,
            'to' => $to,
            ...$context,
        ]);
    }

    private function openInvoice(Subscription $subscription): ?SubscriptionInvoice
    {
        return $subscription->invoices()->where('status', SubscriptionInvoice::STATUS_OPEN)->orderBy('due_at')->orderBy('id')->first();
    }

    private function due(?CarbonInterface $moment, Carbon $now): bool
    {
        return $moment !== null && $moment->lte($now);
    }

    private function periodEnd(string $interval, Carbon $start): Carbon
    {
        return $interval === 'year' ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow();
    }

    /** Run $callback on the subscription re-read under a row lock, so two runners cannot both act. */
    private function locked(Subscription $subscription, callable $callback): mixed
    {
        return $subscription->getConnection()->transaction(function () use ($subscription, $callback) {
            $locked = Subscription::query()->with('plan')->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            return $callback($locked);
        });
    }
}
