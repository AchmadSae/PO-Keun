<?php

namespace Tests\Feature\Platform;

use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Platform\Billing\SubscriptionLifecycle;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\SubscriptionInvoice;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Capabilities\PlanLimits;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * P6-03: what a tenant may do in each subscription status, and the numeric limits of its plan.
 * past_due/grace keep full access with a warning; anything that grants nothing leads to the
 * subscription page; limits stop adding outlets and users past the plan. Works on test-a and rolls back.
 */
class SubscriptionEntitlementTest extends TestCase
{
    private Subscription $subscription;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-01-01 10:00:00');
        $this->subscription = Subscription::query()->where('tenant_id', 'test-a')->sole();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_trialing_and_active_show_no_warning_and_full_access(): void
    {
        foreach (['trialing', 'active'] as $status) {
            $this->setStatus($status);

            $this->actingAs($this->superAdmin())->get(route('products.index'))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->where('subscriptionWarning', null));
        }
    }

    public function test_past_due_and_grace_keep_full_access_with_a_warning_and_the_suspension_date(): void
    {
        $this->billedSubscription();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('products.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('subscriptionWarning.status', 'past_due')
                ->where('subscriptionWarning.invoice.number', $this->subscription->invoices()->sole()->number)
                ->where('subscriptionWarning.suspends_at', Carbon::parse('2027-01-01 10:00:00')->addDays(10)->toIso8601String()));
        $this->assertTrue(app(CapabilityChecker::class)->allows('core.pos.checkout'));

        $this->setStatus('grace', ['grace_ends_at' => now()->addDays(5)]);

        $this->actingAs($admin)->get(route('products.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('subscriptionWarning.status', 'grace')
                ->where('subscriptionWarning.suspends_at', now()->addDays(5)->toIso8601String()));
        $this->assertTrue(app(CapabilityChecker::class)->allows('core.pos.checkout'));
    }

    public function test_the_warning_hides_the_invoice_from_users_who_are_not_the_account_owner(): void
    {
        $this->billedSubscription();
        $cashier = User::factory()->create();
        $cashier->givePermissionTo(Permission::firstOrCreate(['name' => 'dashboard-access', 'guard_name' => 'web']));

        $this->actingAs($cashier)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('subscriptionWarning.status', 'past_due')
                ->where('subscriptionWarning.invoice', null));
    }

    public function test_suspended_leads_every_dashboard_page_to_the_subscription_page_and_denies_business_features(): void
    {
        $this->billedSubscription();
        $this->setStatus('suspended');
        $admin = $this->superAdmin();

        foreach (['dashboard', 'products.index', 'transactions.index', 'users.index', 'outlets.index'] as $name) {
            $this->actingAs($admin)->get(route($name))->assertRedirect(route('subscription.show'));
        }

        $this->actingAs($admin)->post(route('outlets.switch'), ['outlet_id' => 1])->assertRedirect(route('subscription.show'));
        $this->actingAs($admin)->getJson(route('products.index'))->assertForbidden();
        $this->assertSame([], app(CapabilityChecker::class)->all());
    }

    public function test_the_subscription_page_and_profile_stay_reachable_while_suspended(): void
    {
        $this->billedSubscription();
        $this->setStatus('suspended');
        $invoice = $this->subscription->invoices()->sole();

        $this->actingAs($this->superAdmin())->get(route('subscription.show'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Dashboard/Subscription/Show')
                ->where('subscription.status', 'suspended')
                ->where('subscription.grants', false)
                ->where('subscription.invoice.number', $invoice->number)
                ->where('subscription.invoice.amount', 150000)
                ->where('canSeeInvoice', true));

        $this->actingAs($this->superAdmin())->get(route('profile.edit'))->assertOk();
    }

    public function test_only_the_account_owner_sees_invoice_details_on_the_page(): void
    {
        $this->billedSubscription();
        $this->setStatus('suspended');
        $staff = User::factory()->create();

        $this->actingAs($staff)->get(route('subscription.show'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('subscription.invoice', null)
                ->where('canSeeInvoice', false));
    }

    public function test_the_page_is_also_available_while_active(): void
    {
        $this->setStatus('active');

        $this->actingAs($this->superAdmin())->get(route('subscription.show'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('subscription.status', 'active')->where('subscription.grants', true));
    }

    public function test_cancelled_expired_and_missing_subscriptions_are_gated_too(): void
    {
        $admin = $this->superAdmin();

        foreach (['cancelled', 'expired'] as $status) {
            $this->setStatus($status);
            $this->actingAs($admin)->get(route('products.index'))->assertRedirect(route('subscription.show'));
            $this->actingAs($admin)->get(route('subscription.show'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('subscription.status', $status));
        }

        $this->subscription->delete();
        app(CapabilityChecker::class)->forget();

        $this->actingAs($admin)->get(route('products.index'))->assertRedirect(route('subscription.show'));
        $this->actingAs($admin)->get(route('subscription.show'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('subscription.status', 'none'));
    }

    public function test_paying_while_suspended_gives_access_back(): void
    {
        $this->billedSubscription();
        $this->setStatus('suspended');
        $admin = $this->superAdmin();
        $this->actingAs($admin)->get(route('products.index'))->assertRedirect(route('subscription.show'));

        app(SubscriptionLifecycle::class)->markInvoicePaid($this->subscription->invoices()->sole());

        $this->actingAs($admin)->get(route('products.index'))->assertOk();
        $this->assertTrue(app(CapabilityChecker::class)->allows('core.pos.checkout'));
    }

    public function test_tenant_login_and_logout_are_not_gated(): void
    {
        $this->setStatus('suspended');

        $this->get(route('login'))->assertOk();
        $this->actingAs($this->superAdmin())->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_the_outlet_limit_of_the_plan_stops_adding_active_outlets(): void
    {
        $this->setPlanLimits(['outlets' => 2, 'users' => 99]);
        $admin = $this->superAdmin();
        $this->assertSame(1, Outlet::query()->active()->count());

        $this->actingAs($admin)->post(route('outlets.store'), ['code' => 'cab-1', 'name' => 'Cabang Satu'])
            ->assertRedirect(route('outlets.index'));
        $this->assertSame(2, Outlet::query()->active()->count());

        $this->actingAs($admin)->post(route('outlets.store'), ['code' => 'cab-2', 'name' => 'Cabang Dua'])
            ->assertSessionHasErrors('name');
        $this->assertDatabaseMissing('outlets', ['code' => 'cab-2']);
        $this->assertStringContainsString('2 outlet', session('errors')->first('name'));
    }

    public function test_inactive_outlets_do_not_count_and_cannot_be_switched_on_over_the_limit(): void
    {
        $this->setPlanLimits(['outlets' => 1]);
        $admin = $this->superAdmin();
        $inactive = Outlet::query()->create(['code' => 'old', 'name' => 'Lama', 'is_default' => false, 'active' => false]);

        // Adding an inactive outlet is fine at the limit; turning one on is not.
        $this->actingAs($admin)->post(route('outlets.store'), ['code' => 'arsip', 'name' => 'Arsip', 'active' => false])
            ->assertRedirect(route('outlets.index'));
        $this->actingAs($admin)->put(route('outlets.update', $inactive), ['code' => 'old', 'name' => 'Lama', 'active' => true])
            ->assertSessionHasErrors('name');
        $this->assertFalse($inactive->fresh()->active);
    }

    public function test_a_plan_without_a_limit_is_unlimited_and_existing_data_is_never_removed(): void
    {
        $this->setPlanLimits(['users' => 3]);
        $planLimits = app(PlanLimits::class);

        $this->assertNull($planLimits->limit('outlets'));
        $planLimits->ensureWithin('outlets', 10_000, 'outlet', 'name');

        // Already above the limit: nothing is deleted, only adding stops.
        $this->setPlanLimits(['outlets' => 1]);
        Outlet::query()->create(['code' => 'x', 'name' => 'X', 'is_default' => false, 'active' => true]);
        $this->assertSame(2, Outlet::query()->active()->count());
        $this->actingAs($this->superAdmin())->post(route('outlets.store'), ['code' => 'y', 'name' => 'Y'])->assertSessionHasErrors('name');
        $this->assertSame(2, Outlet::query()->active()->count());
    }

    public function test_the_user_limit_stops_creating_users_from_the_dashboard(): void
    {
        $admin = $this->superAdmin();
        $this->setPlanLimits(['users' => User::query()->count()]);
        Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);
        $payload = ['name' => 'Kasir Baru', 'email' => 'baru@example.test', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass', 'selectedRoles' => ['cashier']];

        $this->withSession($this->recentlyConfirmedSession())->actingAs($admin)->post(route('users.store'), $payload)
            ->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'baru@example.test']);

        $this->setPlanLimits(['users' => User::query()->count() + 1]);
        $this->withSession($this->recentlyConfirmedSession())->actingAs($admin)->post(route('users.store'), $payload)
            ->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'baru@example.test']);
    }

    public function test_a_tenant_without_a_granting_subscription_has_no_room_for_anything(): void
    {
        $this->setStatus('suspended');

        $this->assertSame(0, app(PlanLimits::class)->limit('outlets'));
    }

    public function test_limits_belong_to_the_current_tenants_plan_only(): void
    {
        $this->setPlanLimits(['outlets' => 1]);
        $other = Subscription::query()->where('tenant_id', 'test-b')->sole();
        $other->update(['plan_id' => Plan::query()->where('code', 'growth')->value('id')]);

        $this->assertSame(1, app(PlanLimits::class)->limit('outlets'));
        $this->assertSame(5, $other->fresh()->plan->limits['outlets']);
    }

    private function setStatus(string $status, array $extra = []): void
    {
        $this->subscription->forceFill(['status' => $status, ...$extra])->save();
        app(CapabilityChecker::class)->forget();
    }

    /** A paid plan with an open invoice, past_due, as the lifecycle leaves it when a trial ends unpaid. */
    private function billedSubscription(): void
    {
        $starter = Plan::query()->where('code', 'starter')->firstOrFail();
        $plan = Plan::query()->create([
            'code' => 'pro-test', 'name' => 'Pro (test)', 'price' => 150000, 'interval' => 'month',
            'limits' => ['outlets' => 1, 'users' => 3], 'supported_verticals' => $starter->supported_verticals, 'active' => true,
        ]);
        $plan->capabilities()->sync($starter->capabilities()->pluck('capabilities.id')->all());

        $this->subscription->update(['plan_id' => $plan->id, 'trial_ends_at' => now()]);
        app(SubscriptionLifecycle::class)->advance($this->subscription);
        $this->subscription = $this->subscription->fresh();
        $this->assertSame('past_due', $this->subscription->status);
        $this->assertSame('open', SubscriptionInvoice::query()->sole()->status);
    }

    private function setPlanLimits(array $limits): void
    {
        $this->subscription->plan->update(['limits' => $limits]);
        app(CapabilityChecker::class)->forget();
    }

    private function superAdmin(): User
    {
        Permission::firstOrCreate(['name' => 'dashboard-access', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));

        return $user;
    }
}
