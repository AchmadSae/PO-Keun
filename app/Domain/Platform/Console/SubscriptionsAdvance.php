<?php

namespace App\Domain\Platform\Console;

use App\Domain\Platform\Billing\SubscriptionLifecycle;
use App\Domain\Platform\Models\Subscription;
use Illuminate\Console\Command;
use Throwable;

/**
 * Central scheduler tick (P6-01): bills trials and periods that ended and moves unpaid subscriptions
 * through past_due, grace and suspended. Safe to run as often as wanted; a failure in one
 * subscription is reported and does not stop the others.
 */
class SubscriptionsAdvance extends Command
{
    protected $signature = 'subscriptions:advance';

    protected $description = 'Advance subscription statuses (trial, billing, past_due, grace, suspended) by the clock';

    public function handle(SubscriptionLifecycle $lifecycle): int
    {
        $failures = 0;
        $moved = 0;

        Subscription::query()
            ->whereIn('status', SubscriptionLifecycle::ADVANCING_STATUSES)
            ->orderBy('id')
            ->each(function (Subscription $subscription) use ($lifecycle, &$failures, &$moved) {
                try {
                    $entered = $lifecycle->advance($subscription);

                    if ($entered !== []) {
                        $moved++;
                        $this->line("[{$subscription->tenant_id}] {$subscription->status} -> ".implode(' -> ', $entered));
                    }
                } catch (Throwable $e) {
                    $failures++;
                    report($e);
                    $this->error("[{$subscription->tenant_id}] failed: ".class_basename($e));
                }
            });

        $this->info("{$moved} subscription(s) moved, {$failures} failed.");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
