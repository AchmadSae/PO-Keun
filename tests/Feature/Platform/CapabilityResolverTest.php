<?php

namespace Tests\Feature\Platform;

use App\Domain\Fnb\Models\Table;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Platform\Models\Capability;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Models\TenantProfile;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * P3-01 (ADR-0003): capabilities = registry ∩ business profile ∩ subscription plan, deny by default,
 * enforced on routes (not only the menu). Runs inside test-a (profile fnb, starter plan) and rolls back.
 */
class CapabilityResolverTest extends TestCase
{
    private Tenant $current;

    protected function setUp(): void
    {
        parent::setUp();

        $this->current = tenant();
    }

    public function test_fnb_tenant_gets_core_and_fnb_capabilities_but_no_retail(): void
    {
        $checker = app(CapabilityChecker::class);

        $this->assertSame('fnb', $checker->profile());
        $this->assertTrue($checker->allows('core.pos.checkout'));
        $this->assertTrue($checker->allows('fnb.qr_order.checkout'));
        $this->assertFalse($checker->allows('retail.barcode.scan'));
        $this->assertFalse($checker->allows('unknown.module.action'));
    }

    public function test_retail_tenant_gets_core_and_retail_capabilities_but_no_fnb(): void
    {
        $this->assignProfile('retail_store');
        $checker = app(CapabilityChecker::class);

        $this->assertSame('retail_store', $checker->profile());
        $this->assertTrue($checker->allows('core.pos.checkout'));
        $this->assertTrue($checker->allows('retail.barcode.scan'));
        $this->assertFalse($checker->allows('fnb.qr_order.checkout'));
        $this->assertFalse($checker->allows('fnb.table.manage'));
        // Not enabled by default for any profile.
        $this->assertFalse($checker->allows('retail.traceability.manage'));
    }

    public function test_retail_tenant_cannot_open_qr_ordering_even_with_a_valid_table(): void
    {
        $table = Table::create(['name' => 'Meja 1', 'qr_uuid' => (string) Str::uuid()]);

        $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))->assertOk();

        $this->assignProfile('retail_store');

        $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))->assertNotFound();
        $this->postJson(route('api.qr.checkout', ['session' => (string) Str::uuid()]), [
            'items' => [['product_id' => 1, 'qty' => 1]],
            'payment_method' => 'cash',
        ])->assertNotFound();
    }

    public function test_everything_is_denied_without_a_granting_subscription(): void
    {
        $user = $this->superAdmin();
        $this->actingAs($user)->get(route('products.index'))->assertOk();

        foreach (['suspended', 'cancelled', 'expired'] as $status) {
            Subscription::query()->where('tenant_id', $this->current->id)->update(['status' => $status]);
            app(CapabilityChecker::class)->forget();

            $this->assertSame([], app(CapabilityChecker::class)->all(), "status {$status} still grants capabilities");
            // Super-admin bypasses permissions, never capabilities. Pages lead to the subscription page (P6-03);
            // a request that wants JSON gets a plain 403.
            $this->actingAs($user)->get(route('products.index'))->assertRedirect(route('subscription.show'));
            $this->actingAs($user)->getJson(route('products.index'))->assertForbidden();
        }

        Subscription::query()->where('tenant_id', $this->current->id)->delete();
        app(CapabilityChecker::class)->forget();
        $this->assertSame([], app(CapabilityChecker::class)->all());
    }

    public function test_a_capability_missing_from_the_plan_is_denied_on_its_routes(): void
    {
        $user = $this->superAdmin();

        $plan = Plan::query()->where('code', 'starter')->sole();
        $plan->capabilities()->detach(Capability::query()->where('code', 'core.returns.manage')->value('id'));
        app(CapabilityChecker::class)->forget();

        $this->assertFalse(app(CapabilityChecker::class)->allows('core.returns.manage'));
        $this->actingAs($user)->get(route('sales-returns.index'))->assertForbidden();
        $this->actingAs($user)->get(route('transactions.history'))->assertOk();
    }

    public function test_missing_or_inconsistent_profile_assignment_denies_everything(): void
    {
        TenantProfile::query()->update(['enabled_business_profiles' => ['retail_store']]);
        app(CapabilityChecker::class)->forget();
        $this->assertSame([], app(CapabilityChecker::class)->all(), 'default profile outside the enabled list must deny');

        TenantProfile::query()->delete();
        app(CapabilityChecker::class)->forget();
        $this->assertNull(app(CapabilityChecker::class)->profile());
        $this->assertSame([], app(CapabilityChecker::class)->all());
    }

    public function test_inactive_registry_entries_are_denied(): void
    {
        Capability::query()->where('code', 'core.reports.view')->update(['active' => false]);
        app(CapabilityChecker::class)->forget();

        $this->assertFalse(app(CapabilityChecker::class)->allows('core.reports.view'));
        $this->assertTrue(app(CapabilityChecker::class)->allows('core.pos.checkout'));
    }

    public function test_capabilities_and_profile_are_shared_with_the_frontend(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('businessProfile', 'fnb')
                ->where('capabilities', fn ($codes) => collect($codes)->contains('fnb.qr_order.checkout')
                    && ! collect($codes)->contains('retail.barcode.scan')));

        $this->assignProfile('retail_store');

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('businessProfile', 'retail_store')
                ->where('capabilities', fn ($codes) => collect($codes)->contains('retail.barcode.scan')
                    && ! collect($codes)->contains('fnb.qr_order.checkout')));
    }

    public function test_capability_codes_use_the_approved_three_part_format(): void
    {
        $codes = Capability::query()->pluck('code');

        $this->assertNotEmpty($codes);
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^(core|fnb|retail)\.[a-z_]+\.[a-z_]+$/', $code);
        }
    }

    private function assignProfile(string $profile): void
    {
        app(TenantProfileAssigner::class)->assign($this->current, $profile);
    }

    private function superAdmin(): User
    {
        Permission::firstOrCreate(['name' => 'dashboard-access', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));

        return $user;
    }
}
