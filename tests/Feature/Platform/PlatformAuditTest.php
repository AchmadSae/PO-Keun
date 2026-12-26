<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Audit\OperatorContext;
use App\Domain\Platform\Backup\DatabaseDumper;
use App\Domain\Platform\Billing\SubscriptionLifecycle;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlatformAuditEvent;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use LogicException;
use Tests\TestCase;

/**
 * P6-05: every state-changing operator action is in the audit log, with a real actor, secrets redacted,
 * append-only, and readable at /platform/audit. Central context; rolls back.
 */
class PlatformAuditTest extends TestCase
{
    protected ?string $tenant = null;

    private PlatformUser $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingOnCentral();
        $this->operator = PlatformUser::create(['name' => 'Ops', 'email' => 'ops@pokeun.test', 'password' => 'secret-pass', 'role' => 'owner']);
    }

    public function test_login_and_logout_are_recorded_with_the_operator_as_actor(): void
    {
        $this->post('http://localhost/platform/login', ['email' => 'ops@pokeun.test', 'password' => 'secret-pass'])->assertRedirect();
        $this->post('http://localhost/platform/logout')->assertRedirect();

        $events = PlatformAuditEvent::query()->orderBy('id')->get();
        $this->assertSame(['platform.login', 'platform.logout'], $events->pluck('event')->all());
        $this->assertSame(['platform_user', 'platform_user'], $events->pluck('actor_type')->all());
        $this->assertSame([(string) $this->operator->id, (string) $this->operator->id], $events->pluck('actor_id')->all());
    }

    public function test_secrets_in_the_context_are_redacted_before_they_are_stored(): void
    {
        $event = PlatformAuditEvent::record('test.event', 'test-a', [
            'email' => 'a@b.test',
            'password' => 'hunter2',
            'nested' => ['api_key' => 'abc', 'callback_token' => 'xyz', 'note' => 'keep'],
        ]);

        $this->assertEquals(
            ['email' => 'a@b.test', 'password' => '[redacted]', 'nested' => ['api_key' => '[redacted]', 'callback_token' => '[redacted]', 'note' => 'keep']],
            $event->fresh()->context,
        );
    }

    public function test_the_log_cannot_be_changed_or_deleted_by_the_model_or_by_raw_queries(): void
    {
        $event = PlatformAuditEvent::record('test.event');

        try {
            $event->update(['event' => 'tampered']);
            $this->fail('The model must refuse updates.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        try {
            $event->delete();
            $this->fail('The model must refuse deletes.');
        } catch (LogicException) {
        }

        foreach (['update platform_audit_events set event = \'x\'', 'delete from platform_audit_events'] as $sql) {
            try {
                // A savepoint, so the refused statement does not poison the test transaction.
                DB::connection('central')->transaction(fn () => DB::connection('central')->statement($sql));
                $this->fail("The database must refuse: {$sql}");
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }

        $this->assertSame('test.event', $event->fresh()->event);
    }

    public function test_cli_events_get_the_terminal_identity_and_scheduled_work_stays_system(): void
    {
        $this->billedSubscription();
        $this->artisan('subscriptions:advance')->assertSuccessful();

        $this->assertSame(['system'], PlatformAuditEvent::query()->pluck('actor_type')->unique()->values()->all());

        $event = PlatformAuditEvent::record('tenant.provisioned', 'test-a', [], 'cli');
        $this->assertSame('cli', $event->actor_type);
        $this->assertMatchesRegularExpression('/^.+@.+$/', $event->actor_id);
    }

    public function test_marking_an_invoice_paid_by_hand_is_attributed_to_the_terminal_user_and_covers_the_state_changes(): void
    {
        $invoice = $this->openInvoice();

        $this->artisan('subscriptions:mark-paid', ['number' => $invoice->number, '--provider-ref' => 'ref-1'])->assertSuccessful();

        $marked = PlatformAuditEvent::query()->where('event', 'subscription.invoice_marked_paid')->sole();
        $this->assertSame('cli', $marked->actor_type);
        $this->assertSame(OperatorContext::osIdentity(), $marked->actor_id);
        $this->assertEquals(['invoice' => $invoice->number, 'amount' => 150000, 'provider_ref' => 'ref-1', 'via' => 'cli'], $marked->context);
        $this->assertSame('test-a', $marked->tenant_id);
        // The lifecycle's own event belongs to the same person, not to "system".
        $this->assertSame('cli', PlatformAuditEvent::query()->where('event', 'subscription.recovered')->sole()->actor_type);
    }

    public function test_an_operator_flag_attributes_the_action_to_that_account(): void
    {
        $invoice = $this->openInvoice();

        $this->artisan('subscriptions:mark-paid', ['number' => $invoice->number, '--operator' => 'ops@pokeun.test'])->assertSuccessful();

        foreach (PlatformAuditEvent::query()->whereIn('event', ['subscription.invoice_marked_paid', 'subscription.recovered'])->get() as $event) {
            $this->assertSame('platform_user', $event->actor_type);
            $this->assertSame((string) $this->operator->id, $event->actor_id);
        }
    }

    public function test_an_unknown_or_disabled_operator_stops_the_command_before_anything_changes(): void
    {
        $invoice = $this->openInvoice();
        PlatformUser::create(['name' => 'Old', 'email' => 'old@pokeun.test', 'password' => 'secret-pass', 'status' => 'disabled']);

        foreach (['nobody@pokeun.test', 'old@pokeun.test'] as $email) {
            $this->artisan('subscriptions:mark-paid', ['number' => $invoice->number, '--operator' => $email])
                ->expectsOutputToContain('No active platform operator')
                ->assertFailed();
        }

        $this->assertSame('open', $invoice->fresh()->status);
        $this->assertSame(0, PlatformAuditEvent::query()->where('event', 'subscription.invoice_marked_paid')->count());
        $this->artisan('tenant:create', ['slug' => 'audit-x', 'name' => 'X', '--operator' => 'nobody@pokeun.test'])->assertFailed();
        $this->assertNull(Tenant::find('audit-x'));
    }

    public function test_password_reset_backfill_and_tenant_start_are_attributed_to_the_operator(): void
    {
        $this->artisan('tenant:backfill-profile', ['--tenants' => ['test-a'], '--operator' => 'ops@pokeun.test'])->assertSuccessful();

        $event = PlatformAuditEvent::query()->where('event', 'tenant.profile_backfilled')->sole();
        $this->assertSame((string) $this->operator->id, $event->actor_id);
        $this->assertEquals(['tenants' => ['test-a'], 'failed' => 0, 'via' => 'cli'], $event->context);

        $this->artisan('tenant:reset-admin-password', ['tenant' => 'test-a', 'email' => 'missing@x.test', '--operator' => 'ops@pokeun.test'])->assertFailed();
        $this->assertSame(0, PlatformAuditEvent::query()->where('event', 'tenant.admin_password_reset')->count(), 'Nothing is recorded when nothing was reset.');
    }

    public function test_manual_backups_and_drills_are_audited_but_the_nightly_run_is_not(): void
    {
        Storage::fake('backups');
        config(['backup.disk' => 'backups', 'backup.tenant_files_root' => sys_get_temp_dir().'/pokeun-no-files']);
        $this->app->instance(DatabaseDumper::class, new AuditFakeDumper);

        $this->artisan('backups:run')->assertSuccessful();
        $this->assertSame(0, PlatformAuditEvent::query()->where('event', 'backup.run')->count(), 'The scheduled run has no operator.');

        $this->artisan('backups:run', ['--tenant' => 'test-a', '--operator' => 'ops@pokeun.test'])->assertSuccessful();
        $run = PlatformAuditEvent::query()->where('event', 'backup.run')->sole();
        $this->assertSame('test-a', $run->tenant_id);
        $this->assertSame((string) $this->operator->id, $run->actor_id);
        $this->assertEquals(['scope' => 'tenant', 'completed' => 1, 'failed' => 0, 'via' => 'cli'], $run->context);

        $this->artisan('backups:drill', ['tenant' => 'test-a'])->assertSuccessful();
        $this->artisan('backups:drill', ['tenant' => 'no-such-tenant'])->assertFailed();

        $drills = PlatformAuditEvent::query()->where('event', 'backup.drill')->orderBy('id')->get();
        $this->assertSame(['ok', 'failed'], $drills->map(fn ($e) => $e->context['result'])->all());
        $this->assertSame(['test-a', 'no-such-tenant'], $drills->pluck('tenant_id')->all());
    }

    public function test_the_audit_page_needs_an_operator_login(): void
    {
        $this->get('http://localhost/platform/audit')->assertRedirect('http://localhost/platform/login');
    }

    public function test_the_audit_page_lists_events_newest_first_with_readable_actors(): void
    {
        PlatformAuditEvent::record('tenant.provisioned', 'test-a', ['plan' => 'starter'], 'cli', 'deploy@srv1');
        PlatformAuditEvent::record('platform.logout', null, [], 'platform_user', (string) $this->operator->id);
        PlatformAuditEvent::record('subscription.past_due', 'test-b', [], 'system');

        $this->actingAs($this->operator, 'platform')->get('http://localhost/platform/audit')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Platform/Audit')
                ->where('events.data.0.event', 'subscription.past_due')
                ->where('events.data.0.actor', 'system')
                ->where('events.data.1.actor', 'ops@pokeun.test (operator)')
                ->where('events.data.2.actor', 'CLI deploy@srv1')
                ->where('events.data.2.context.plan', 'starter')
                ->where('events.total', 3)
                ->has('eventNames', 3));
    }

    public function test_filters_narrow_by_event_tenant_actor_and_date(): void
    {
        PlatformAuditEvent::record('tenant.provisioned', 'test-a', [], 'cli', 'deploy@srv1');
        PlatformAuditEvent::record('subscription.past_due', 'test-a', [], 'system');
        PlatformAuditEvent::record('subscription.past_due', 'test-b', [], 'system');
        PlatformAuditEvent::record('platform.logout', null, [], 'platform_user', (string) $this->operator->id);
        DB::connection('central')->statement('alter table platform_audit_events disable trigger platform_audit_events_append_only');
        DB::table('platform_audit_events')->where('event', 'tenant.provisioned')->update(['created_at' => '2026-01-10 12:00:00']);
        DB::connection('central')->statement('alter table platform_audit_events enable trigger platform_audit_events_append_only');

        $count = fn (array $query) => $this->actingAs($this->operator, 'platform')->get('http://localhost/platform/audit?'.http_build_query($query))
            ->assertOk()->viewData('page')['props']['events']['total'];

        $this->assertSame(2, $count(['event' => 'subscription.past_due']));
        $this->assertSame(2, $count(['tenant' => 'test-a']));
        $this->assertSame(1, $count(['tenant' => 'test-a', 'event' => 'subscription.past_due']));
        $this->assertSame(1, $count(['actor' => 'deploy@']));
        $this->assertSame(1, $count(['actor' => 'ops@pokeun']), 'An operator is found by email, not only by id.');
        $this->assertSame(1, $count(['from' => '2026-01-10', 'to' => '2026-01-10']));
        $this->assertSame(3, $count(['from' => '2026-12-01']));
    }

    public function test_the_page_is_paginated_keeps_filters_and_redacts_old_rows_on_read(): void
    {
        foreach (range(1, 55) as $i) {
            PlatformAuditEvent::record('subscription.renewed', 'test-a', ['n' => $i]);
        }
        DB::table('platform_audit_events')->insert(['event' => 'legacy.event', 'context' => json_encode(['password' => 'oldsecret']), 'created_at' => now()]);

        $page = $this->actingAs($this->operator, 'platform')->get('http://localhost/platform/audit?tenant=test-a&page=2')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('events.current_page', 2)->where('events.last_page', 2)->has('events.data', 5))
            ->viewData('page')['props']['events'];
        $this->assertStringContainsString('tenant=test-a', $page['prev_page_url']);

        $legacy = $this->actingAs($this->operator, 'platform')->get('http://localhost/platform/audit?event=legacy.event')->viewData('page')['props']['events']['data'][0];
        $this->assertSame(['password' => '[redacted]'], $legacy['context']);
    }

    public function test_an_invalid_date_range_is_rejected(): void
    {
        $this->actingAs($this->operator, 'platform')->get('http://localhost/platform/audit?from=2026-12-10&to=2026-12-01')
            ->assertSessionHasErrors('to');
    }

    /** A paid plan with an open invoice, as the lifecycle leaves it when a trial ends unpaid. */
    private function billedSubscription(): Subscription
    {
        Carbon::setTestNow('2027-01-01 10:00:00');
        $starter = Plan::query()->where('code', 'starter')->firstOrFail();
        $plan = Plan::query()->create([
            'code' => 'pro-test', 'name' => 'Pro (test)', 'price' => 150000, 'interval' => 'month',
            'supported_verticals' => $starter->supported_verticals, 'active' => true,
        ]);

        $subscription = Subscription::query()->where('tenant_id', 'test-a')->sole();
        $subscription->update(['plan_id' => $plan->id, 'trial_ends_at' => now()->subDay()]);

        return $subscription;
    }

    private function openInvoice()
    {
        $subscription = $this->billedSubscription();
        app(SubscriptionLifecycle::class)->advance($subscription);

        return $subscription->invoices()->sole();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }
}

/** Stands in for pg_dump / pg_restore (the real tools must match the server's major version). */
class AuditFakeDumper implements DatabaseDumper
{
    public function dump(string $database, string $file): void
    {
        file_put_contents($file, 'PGDMP-fake-archive');
    }

    public function verifyArchive(string $file): void {}

    public function restoreIntoNew(string $file, string $database): void {}

    public function scalar(string $database, string $sql): string
    {
        return '5';
    }

    public function drop(string $database): void {}
}
