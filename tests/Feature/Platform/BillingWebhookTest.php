<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Billing\BillingReconciler;
use App\Domain\Platform\Billing\SubscriptionLifecycle;
use App\Domain\Platform\Models\BillingWebhookEvent;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlatformAuditEvent;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\SubscriptionInvoice;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * P6-02: idempotent platform billing webhooks (Midtrans, Xendit) and invoice reconciliation.
 * Central context: the webhook never resolves a tenant. Uses the central subscription of test-a / test-b.
 */
class BillingWebhookTest extends TestCase
{
    private const MIDTRANS_KEY = 'mid-billing-key';

    private const XENDIT_TOKEN = 'xnd-billing-token';

    protected ?string $tenant = null;

    private Subscription $subscription;

    private SubscriptionInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-01-01 10:00:00');
        config([
            'services.midtrans.billing_server_key' => self::MIDTRANS_KEY,
            'services.xendit.billing_callback_token' => self::XENDIT_TOKEN,
        ]);
        $this->actingOnCentral();

        $plan = Plan::query()->create([
            'code' => 'pro-test', 'name' => 'Pro (test)', 'price' => 150000, 'interval' => 'month',
            'supported_verticals' => ['fnb'], 'active' => true,
        ]);
        $this->subscription = Subscription::query()->where('tenant_id', 'test-a')->sole();
        $this->subscription->update(['plan_id' => $plan->id, 'trial_ends_at' => now()->subDay()]);

        app(SubscriptionLifecycle::class)->advance($this->subscription);
        $this->invoice = $this->subscription->invoices()->sole();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_midtrans_settlement_pays_the_invoice_and_activates_the_subscription(): void
    {
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement'))
            ->assertOk()
            ->assertJson(['status' => 'success', 'outcome' => 'applied', 'duplicate' => false]);

        $invoice = $this->invoice->fresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('mid-tx-1', $invoice->provider_ref);
        $this->assertSame('active', $this->subscription->fresh()->status);
        $this->assertSame('test-a', BillingWebhookEvent::query()->sole()->invoice->tenant_id);
    }

    public function test_the_same_notification_delivered_again_is_a_no_op(): void
    {
        $payload = $this->midtrans('settlement');
        $this->postJson('/billing/webhooks/midtrans', $payload)->assertOk();
        $periodEnd = $this->subscription->fresh()->current_period_end;
        $paidAt = $this->invoice->fresh()->paid_at;

        Carbon::setTestNow(now()->addDays(2));
        $this->postJson('/billing/webhooks/midtrans', $payload)
            ->assertOk()
            ->assertJson(['outcome' => 'applied', 'duplicate' => true]);

        $this->assertSame(1, BillingWebhookEvent::query()->count());
        $this->assertSame(2, BillingWebhookEvent::query()->sole()->received_count);
        $this->assertEquals($paidAt, $this->invoice->fresh()->paid_at);
        $this->assertEquals($periodEnd, $this->subscription->fresh()->current_period_end);
    }

    public function test_a_second_paid_event_for_the_same_invoice_settles_nothing_twice(): void
    {
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('capture'))->assertOk()->assertJson(['outcome' => 'applied']);
        $periodEnd = $this->subscription->fresh()->current_period_end;

        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement'))
            ->assertOk()
            ->assertJson(['outcome' => 'already_paid', 'duplicate' => false]);

        $this->assertSame(2, BillingWebhookEvent::query()->count());
        $this->assertEquals($periodEnd, $this->subscription->fresh()->current_period_end);
        $this->assertSame(1, PlatformAuditEvent::query()->where('event', 'subscription.recovered')->count());
    }

    public function test_xendit_paid_callback_pays_the_invoice(): void
    {
        $this->postJson('/billing/webhooks/xendit', $this->xendit('PAID'), ['X-CALLBACK-TOKEN' => self::XENDIT_TOKEN])
            ->assertOk()
            ->assertJson(['outcome' => 'applied']);

        $this->assertSame('paid', $this->invoice->fresh()->status);
        $this->assertSame('xnd-1', $this->invoice->fresh()->provider_ref);

        $this->postJson('/billing/webhooks/xendit', $this->xendit('PAID'), ['X-CALLBACK-TOKEN' => self::XENDIT_TOKEN])
            ->assertOk()
            ->assertJson(['duplicate' => true]);
        $this->assertSame(1, BillingWebhookEvent::query()->count());
    }

    public function test_a_bad_signature_is_rejected_and_stores_nothing(): void
    {
        $payload = $this->midtrans('settlement');
        $payload['signature_key'] = str_repeat('0', 128);

        $this->postJson('/billing/webhooks/midtrans', $payload)->assertForbidden();
        $this->postJson('/billing/webhooks/xendit', $this->xendit('PAID'), ['X-CALLBACK-TOKEN' => 'wrong'])->assertForbidden();
        $this->postJson('/billing/webhooks/xendit', $this->xendit('PAID'))->assertForbidden();

        $this->assertSame(0, BillingWebhookEvent::query()->count());
        $this->assertSame('open', $this->invoice->fresh()->status);
    }

    public function test_an_unconfigured_provider_is_refused(): void
    {
        config(['services.midtrans.billing_server_key' => null, 'services.xendit.billing_callback_token' => '']);

        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement'))->assertStatus(503);
        $this->postJson('/billing/webhooks/xendit', $this->xendit('PAID'), ['X-CALLBACK-TOKEN' => ''])->assertStatus(503);
        $this->assertSame(0, BillingWebhookEvent::query()->count());
    }

    public function test_a_tenants_own_gateway_credentials_do_not_authenticate_billing(): void
    {
        config(['services.midtrans.server_key' => 'tenant-key', 'services.midtrans.billing_server_key' => self::MIDTRANS_KEY]);
        $payload = $this->midtrans('settlement', key: 'tenant-key');

        $this->postJson('/billing/webhooks/midtrans', $payload)->assertForbidden();
    }

    public function test_a_wrong_amount_is_recorded_but_does_not_pay(): void
    {
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement', amount: '1000.00'))
            ->assertOk()
            ->assertJson(['outcome' => 'amount_mismatch']);

        $this->assertSame('open', $this->invoice->fresh()->status);
        $this->assertSame('past_due', $this->subscription->fresh()->status);
    }

    public function test_an_unknown_invoice_is_recorded_and_acknowledged(): void
    {
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement', order: 'INV-UNKNOWN'))
            ->assertOk()
            ->assertJson(['outcome' => 'invoice_not_found']);

        $this->assertNull(BillingWebhookEvent::query()->sole()->subscription_invoice_id);
    }

    public function test_pending_and_failed_notifications_never_change_an_invoice(): void
    {
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('pending'))->assertOk()->assertJson(['outcome' => 'ignored']);
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('expire'))->assertOk()->assertJson(['outcome' => 'ignored']);

        $this->assertSame('open', $this->invoice->fresh()->status);
    }

    public function test_a_late_expiry_cannot_undo_a_payment(): void
    {
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement'))->assertOk();
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('expire'))->assertOk()->assertJson(['outcome' => 'ignored']);

        $this->assertSame('paid', $this->invoice->fresh()->status);
        $this->assertSame('active', $this->subscription->fresh()->status);
    }

    public function test_midtrans_fraud_challenge_is_not_a_payment(): void
    {
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('capture', fraud: 'challenge'))->assertOk()->assertJson(['outcome' => 'ignored']);

        $this->assertSame('open', $this->invoice->fresh()->status);
    }

    public function test_a_void_invoice_that_gets_paid_is_flagged_not_settled(): void
    {
        $this->invoice->update(['status' => 'void']);

        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement'))->assertOk()->assertJson(['outcome' => 'invoice_not_payable']);

        $this->assertSame('void', $this->invoice->fresh()->status);
    }

    public function test_a_provider_reference_cannot_pay_two_invoices(): void
    {
        $other = $this->subscription->invoices()->create([
            'tenant_id' => 'test-a', 'number' => 'INV-OTHER', 'amount' => 150000, 'status' => 'paid',
            'provider_ref' => 'mid-tx-1', 'plan_snapshot' => [],
        ]);

        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement'))->assertOk()->assertJson(['outcome' => 'reference_conflict']);

        $this->assertSame('open', $this->invoice->fresh()->status);
        $this->assertSame('paid', $other->fresh()->status);
    }

    public function test_the_webhook_is_not_served_on_a_tenant_host_and_needs_no_csrf_or_session(): void
    {
        $this->post('http://'.static::domainFor('test-a').'/billing/webhooks/midtrans', $this->midtrans('settlement'))->assertNotFound();

        $this->post('/billing/webhooks/midtrans', $this->midtrans('settlement'))->assertOk();
    }

    public function test_paying_through_the_webhook_never_touches_another_tenants_subscription(): void
    {
        $other = Subscription::query()->where('tenant_id', 'test-b')->sole();

        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement'))->assertOk();

        $this->assertSame('trialing', $other->fresh()->status);
        $this->assertSame(0, SubscriptionInvoice::query()->where('tenant_id', 'test-b')->count());
    }

    public function test_reconcile_is_clean_when_notifications_and_invoices_agree(): void
    {
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement'))->assertOk();

        $this->artisan('subscriptions:reconcile')->expectsOutputToContain('agree')->assertSuccessful();
    }

    public function test_reconcile_reports_problem_events_with_a_failing_exit_code(): void
    {
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement', amount: '1000.00'))->assertOk();
        $this->postJson('/billing/webhooks/midtrans', $this->midtrans('settlement', order: 'INV-UNKNOWN', tx: 'mid-tx-9'))->assertOk();

        $this->artisan('subscriptions:reconcile')
            ->expectsOutputToContain('amount_mismatch')
            ->expectsOutputToContain('invoice_not_found')
            ->assertFailed();
    }

    public function test_reconcile_flags_a_paid_reference_without_a_notification_and_lists_manual_payments_as_info(): void
    {
        $this->invoice->forceFill(['status' => 'paid', 'provider_ref' => 'ghost-ref', 'paid_at' => now()])->save();
        $manual = $this->subscription->invoices()->create([
            'tenant_id' => 'test-a', 'number' => 'INV-MANUAL', 'amount' => 5000, 'status' => 'paid', 'paid_at' => now(), 'plan_snapshot' => [],
        ]);

        $findings = app(BillingReconciler::class)->findings();

        $this->assertSame(['error'], $findings->where('type', 'paid_without_event')->pluck('severity')->all());
        $this->assertSame($this->invoice->number, $findings->firstWhere('type', 'paid_without_event')['reference']);
        $this->assertSame(['info'], $findings->where('type', 'manual_payment')->pluck('severity')->all());
        $this->assertSame($manual->number, $findings->firstWhere('type', 'manual_payment')['reference']);
    }

    public function test_reconcile_flags_a_matching_paid_event_that_left_the_invoice_open(): void
    {
        BillingWebhookEvent::query()->create([
            'provider' => 'midtrans', 'event_id' => 'lost:settlement', 'invoice_number' => $this->invoice->number,
            'provider_status' => 'settlement', 'normalized_status' => 'paid', 'amount' => $this->invoice->amount,
            'outcome' => 'ignored', 'payload' => [], 'received_at' => now(),
        ]);

        $findings = app(BillingReconciler::class)->findings();

        $this->assertSame(['error'], $findings->where('type', 'paid_event_unapplied')->pluck('severity')->all());
    }

    public function test_reconcile_lists_redeliveries_as_info_only(): void
    {
        $payload = $this->midtrans('settlement');
        $this->postJson('/billing/webhooks/midtrans', $payload)->assertOk();
        $this->postJson('/billing/webhooks/midtrans', $payload)->assertOk();

        $this->artisan('subscriptions:reconcile')->expectsOutputToContain('redelivered')->assertSuccessful();
    }

    /** @return array<string, string> a signed Midtrans notification for the invoice under test */
    private function midtrans(string $status, ?string $order = null, string $amount = '150000.00', string $tx = 'mid-tx-1', string $fraud = 'accept', string $key = self::MIDTRANS_KEY): array
    {
        $order ??= $this->invoice->number;

        return [
            'order_id' => $order,
            'status_code' => '200',
            'gross_amount' => $amount,
            'transaction_id' => $tx,
            'transaction_status' => $status,
            'fraud_status' => $fraud,
            'signature_key' => hash('sha512', $order.'200'.$amount.$key),
        ];
    }

    /** @return array<string, mixed> */
    private function xendit(string $status): array
    {
        return ['id' => 'xnd-1', 'external_id' => $this->invoice->number, 'status' => $status, 'amount' => 150000, 'paid_amount' => 150000];
    }
}
