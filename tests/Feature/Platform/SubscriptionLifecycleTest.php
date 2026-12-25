<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Billing\SubscriptionException;
use App\Domain\Platform\Billing\SubscriptionLifecycle;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlatformAuditEvent;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\SubscriptionInvoice;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * P6-01: trialing -> past_due -> grace -> suspended -> active (reactivated), with invoices.
 * Works on the central subscription of test-a (starter, trialing, price 0) and rolls back.
 */
class SubscriptionLifecycleTest extends TestCase
{
    private Subscription $subscription;

    private SubscriptionLifecycle $lifecycle;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-01-01 10:00:00');

        $this->lifecycle = app(SubscriptionLifecycle::class);
        $this->subscription = Subscription::query()->where('tenant_id', 'test-a')->sole();
        $this->subscription->update(['plan_id' => $this->paidPlan()->id, 'trial_ends_at' => now()->addDays(14)]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_running_trial_is_left_alone(): void
    {
        $this->assertSame([], $this->lifecycle->advance($this->subscription, now()->addDays(13)));

        $this->assertSame('trialing', $this->subscription->fresh()->status);
        $this->assertSame(0, $this->subscription->invoices()->count());
    }

    public function test_an_ended_trial_on_a_paid_plan_issues_one_invoice_and_goes_past_due(): void
    {
        $at = now()->addDays(14);

        $this->assertSame(['past_due'], $this->lifecycle->advance($this->subscription, $at));

        $invoice = $this->subscription->invoices()->sole();
        $this->assertSame('past_due', $this->subscription->fresh()->status);
        $this->assertSame('open', $invoice->status);
        $this->assertSame(150000, $invoice->amount);
        $this->assertSame('test-a', $invoice->tenant_id);
        $this->assertEquals($at, $invoice->due_at);
        $this->assertSame('INV-20270115-'.$this->subscription->id.'-001', $invoice->number);
        $this->assertSame('2027-01-15', Carbon::parse($invoice->plan_snapshot['period_start'])->toDateString());
        $this->assertSame('2027-02-15', Carbon::parse($invoice->plan_snapshot['period_end'])->toDateString());
        $this->assertSame('pro-test', $invoice->plan_snapshot['plan']['code']);
        $this->assertTrue(PlatformAuditEvent::query()->where('event', 'subscription.past_due')->where('tenant_id', 'test-a')->exists());
    }

    public function test_running_the_clock_again_changes_nothing(): void
    {
        $at = now()->addDays(14);
        $this->lifecycle->advance($this->subscription, $at);

        $this->assertSame([], $this->lifecycle->advance($this->subscription, $at));
        $this->assertSame([], $this->lifecycle->advance($this->subscription->fresh(), $at->copy()->addHours(2)));

        $this->assertSame(1, $this->subscription->invoices()->count());
        $this->assertSame('past_due', $this->subscription->fresh()->status);
    }

    public function test_unpaid_subscription_moves_to_grace_then_suspended_on_the_configured_days(): void
    {
        config(['subscription.past_due_days' => 3, 'subscription.grace_days' => 7]);
        $due = now()->addDays(14);
        $this->lifecycle->advance($this->subscription, $due);

        $this->assertSame([], $this->lifecycle->advance($this->subscription->fresh(), $due->copy()->addDays(2)));

        $this->assertSame(['grace'], $this->lifecycle->advance($this->subscription->fresh(), $due->copy()->addDays(3)));
        $this->assertEquals($due->copy()->addDays(10), $this->subscription->fresh()->grace_ends_at);

        $this->assertSame([], $this->lifecycle->advance($this->subscription->fresh(), $due->copy()->addDays(9)));
        $this->assertSame(['suspended'], $this->lifecycle->advance($this->subscription->fresh(), $due->copy()->addDays(10)));
        $this->assertSame([], $this->lifecycle->advance($this->subscription->fresh(), $due->copy()->addDays(60)));

        $this->assertSame('suspended', $this->subscription->fresh()->status);
        $this->assertSame('open', $this->subscription->invoices()->sole()->status, 'The invoice stays open so paying it can reactivate.');
    }

    public function test_a_scheduler_that_missed_weeks_catches_up_in_one_run(): void
    {
        $this->assertSame(
            ['past_due', 'grace', 'suspended'],
            $this->lifecycle->advance($this->subscription, now()->addDays(14 + 30)),
        );
        $this->assertSame(1, $this->subscription->invoices()->count());
    }

    public function test_paying_while_past_due_activates_for_the_bought_period(): void
    {
        $due = now()->addDays(14);
        $this->lifecycle->advance($this->subscription, $due);
        $invoice = $this->subscription->invoices()->sole();

        $paid = $this->lifecycle->markInvoicePaid($invoice, $due->copy()->addDay());

        $this->assertSame('paid', $paid->status);
        $subscription = $this->subscription->fresh();
        $this->assertSame('active', $subscription->status);
        $this->assertSame('2027-01-15', $subscription->current_period_start->toDateString());
        $this->assertSame('2027-02-15', $subscription->current_period_end->toDateString());
        $this->assertNull($subscription->grace_ends_at);
        $this->assertTrue(PlatformAuditEvent::query()->where('event', 'subscription.recovered')->exists());
    }

    public function test_paying_a_suspended_subscription_reactivates_it_from_today(): void
    {
        $this->lifecycle->advance($this->subscription, now()->addDays(14 + 30));
        $invoice = $this->subscription->invoices()->sole();
        $payDay = now()->addDays(14 + 40);

        $this->lifecycle->markInvoicePaid($invoice, $payDay, 'prov-1');

        $subscription = $this->subscription->fresh();
        $this->assertSame('active', $subscription->status);
        $this->assertEquals($payDay, $subscription->current_period_start);
        $this->assertEquals($payDay->copy()->addMonth(), $subscription->current_period_end);
        $this->assertSame('prov-1', $invoice->fresh()->provider_ref);
        $this->assertTrue(PlatformAuditEvent::query()->where('event', 'subscription.reactivated')->where('tenant_id', 'test-a')->exists());
    }

    public function test_paying_twice_is_a_no_op(): void
    {
        $this->lifecycle->advance($this->subscription, now()->addDays(14));
        $invoice = $this->subscription->invoices()->sole();

        $first = $this->lifecycle->markInvoicePaid($invoice, now()->addDays(15));
        $periodEnd = $this->subscription->fresh()->current_period_end;
        $second = $this->lifecycle->markInvoicePaid($invoice, now()->addDays(20));

        $this->assertEquals($first->paid_at, $second->fresh()->paid_at);
        $this->assertEquals($periodEnd, $this->subscription->fresh()->current_period_end);
        $this->assertSame(1, PlatformAuditEvent::query()->where('event', 'subscription.recovered')->count());
    }

    public function test_a_void_invoice_cannot_be_paid(): void
    {
        $this->lifecycle->advance($this->subscription, now()->addDays(14));
        $invoice = $this->subscription->invoices()->sole();
        $invoice->update(['status' => 'void']);

        $this->expectException(SubscriptionException::class);

        $this->lifecycle->markInvoicePaid($invoice);
    }

    public function test_a_paid_period_that_ends_is_invoiced_again_and_renewed_on_payment(): void
    {
        $this->lifecycle->advance($this->subscription, now()->addDays(14));
        $this->lifecycle->markInvoicePaid($this->subscription->invoices()->sole(), now()->addDays(14));
        $periodEnd = $this->subscription->fresh()->current_period_end;

        $this->assertSame([], $this->lifecycle->advance($this->subscription->fresh(), $periodEnd->copy()->subMinute()));
        $this->assertSame(['past_due'], $this->lifecycle->advance($this->subscription->fresh(), $periodEnd));

        $renewal = $this->subscription->invoices()->where('status', 'open')->sole();
        $this->assertSame('INV-20270215-'.$this->subscription->id.'-002', $renewal->number);

        $this->lifecycle->markInvoicePaid($renewal, $periodEnd);

        $this->assertSame('active', $this->subscription->fresh()->status);
        $this->assertEquals($periodEnd->copy()->addMonthNoOverflow(), $this->subscription->fresh()->current_period_end);
    }

    public function test_a_free_plan_never_waits_for_payment(): void
    {
        $this->subscription->update(['plan_id' => Plan::query()->where('code', 'starter')->value('id')]);

        $this->assertSame(['active'], $this->lifecycle->advance($this->subscription, now()->addDays(14)));

        $invoice = $this->subscription->invoices()->sole();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame(0, $invoice->amount);
        $this->assertSame('active', $this->subscription->fresh()->status);
        $this->assertSame('2027-02-15', $this->subscription->fresh()->current_period_end->toDateString());
    }

    public function test_changing_the_plan_price_does_not_rewrite_issued_invoices(): void
    {
        $this->lifecycle->advance($this->subscription, now()->addDays(14));

        $this->subscription->plan->update(['price' => 999000]);

        $invoice = $this->subscription->invoices()->sole()->fresh();
        $this->assertSame(150000, $invoice->amount);
        $this->assertSame(150000, $invoice->plan_snapshot['plan']['price']);
    }

    public function test_every_move_is_checked_against_the_transition_table(): void
    {
        $this->subscription->update(['status' => 'suspended']);

        $this->expectException(SubscriptionException::class);

        $reflection = new \ReflectionMethod($this->lifecycle, 'transition');
        $reflection->invoke($this->lifecycle, $this->subscription, 'grace');
    }

    public function test_advancing_one_tenant_never_touches_another(): void
    {
        $other = Subscription::query()->where('tenant_id', 'test-b')->sole();
        $other->update(['trial_ends_at' => now()->addDays(14)]);

        $this->lifecycle->advance($this->subscription, now()->addDays(30));

        $this->assertSame('trialing', $other->fresh()->status);
        $this->assertSame(0, SubscriptionInvoice::query()->where('tenant_id', 'test-b')->count());
        $this->assertSame(0, PlatformAuditEvent::query()->where('tenant_id', 'test-b')->count());
    }

    public function test_capabilities_follow_the_status_without_a_stale_cache(): void
    {
        $checker = app(CapabilityChecker::class);
        $this->assertTrue($checker->allows('core.pos.checkout'));

        $this->lifecycle->advance($this->subscription, now()->addDays(14 + 30));
        $this->assertFalse($checker->allows('core.pos.checkout'), 'Suspended grants nothing.');

        $this->lifecycle->markInvoicePaid($this->subscription->invoices()->sole(), now()->addDays(14 + 31));
        $this->assertTrue($checker->allows('core.pos.checkout'), 'Reactivated grants again.');
    }

    public function test_advance_command_moves_due_subscriptions_and_reports(): void
    {
        $this->subscription->update(['trial_ends_at' => now()->subDay()]);

        $this->artisan('subscriptions:advance')
            ->expectsOutputToContain('[test-a] trialing -> past_due')
            ->assertSuccessful();

        $this->assertSame('past_due', $this->subscription->fresh()->status);

        $this->artisan('subscriptions:advance')->expectsOutputToContain('0 subscription(s) moved')->assertSuccessful();
    }

    public function test_mark_paid_command_settles_the_invoice_and_rejects_unknown_numbers(): void
    {
        $this->lifecycle->advance($this->subscription, now()->addDays(14));
        $invoice = $this->subscription->invoices()->sole();

        $this->artisan('subscriptions:mark-paid', ['number' => 'INV-NOPE'])->assertFailed();

        $this->artisan('subscriptions:mark-paid', ['number' => $invoice->number])->assertSuccessful();

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('active', $this->subscription->fresh()->status);
    }

    private function paidPlan(): Plan
    {
        $starter = Plan::query()->where('code', 'starter')->firstOrFail();

        $plan = Plan::query()->create([
            'code' => 'pro-test',
            'name' => 'Pro (test)',
            'price' => 150000,
            'interval' => 'month',
            'supported_verticals' => $starter->supported_verticals,
            'active' => true,
        ]);
        $plan->capabilities()->sync($starter->capabilities()->pluck('capabilities.id')->all());

        return $plan;
    }
}
