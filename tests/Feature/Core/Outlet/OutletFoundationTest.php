<?php

namespace Tests\Feature\Core\Outlet;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Cashier\Services\CashierShiftService;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * P3-02 part 1 (ADR-0004): outlets, outlet access, the current outlet, shifts bound to an
 * outlet, and the outlet's business profile override in the capability check.
 */
class OutletFoundationTest extends TestCase
{
    private Outlet $default;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'dashboard-access', 'outlets-access', 'outlets-create', 'outlets-update', 'outlets-delete',
            'cashier-shifts-access', 'cashier-shifts-open', 'cashier-shifts-close', 'products-access',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->default = Outlet::default();
    }

    public function test_every_tenant_has_exactly_one_default_outlet(): void
    {
        $this->assertNotNull($this->default);
        $this->assertSame('Outlet Utama', $this->default->name);
        $this->assertTrue($this->default->active);

        $this->expectException(QueryException::class);
        DB::transaction(fn () => Outlet::create(['code' => 'DUA', 'name' => 'Dua', 'is_default' => true]));
    }

    public function test_user_without_assignment_works_in_the_default_outlet(): void
    {
        $user = $this->userWith(['dashboard-access']);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('currentOutlet.id', $this->default->id)
                ->where('outlets', fn ($outlets) => collect($outlets)->pluck('id')->all() === [$this->default->id]));
    }

    public function test_assigned_user_only_works_in_their_outlets(): void
    {
        $branch = $this->outlet('CABANG', 'Cabang');
        $user = $this->userWith(['dashboard-access']);
        $branch->users()->attach($user->id);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('currentOutlet.id', $branch->id)
                ->where('outlets', fn ($outlets) => collect($outlets)->pluck('id')->all() === [$branch->id]));

        $this->actingAs($user)->post(route('outlets.switch'), ['outlet_id' => $this->default->id])->assertForbidden();

        // A stale session choice is ignored once access is gone.
        $this->actingAs($user)->withSession([ResolveCurrentOutlet::SESSION_KEY => $this->default->id])
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('currentOutlet.id', $branch->id));
    }

    public function test_super_admin_can_switch_to_any_active_outlet_but_not_an_inactive_one(): void
    {
        $branch = $this->outlet('CABANG', 'Cabang');
        $closed = $this->outlet('TUTUP', 'Tutup', ['active' => false]);
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post(route('outlets.switch'), ['outlet_id' => $branch->id])
            ->assertSessionHas(ResolveCurrentOutlet::SESSION_KEY, $branch->id);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('currentOutlet.id', $branch->id));

        $this->actingAs($admin)->post(route('outlets.switch'), ['outlet_id' => $closed->id])->assertForbidden();
    }

    public function test_an_open_shift_belongs_to_the_current_outlet_and_decides_the_outlet(): void
    {
        $branch = $this->outlet('CABANG', 'Cabang');
        $cashier = $this->userWith(['dashboard-access', 'cashier-shifts-access', 'cashier-shifts-open']);
        $branch->users()->attach($cashier->id);
        $this->default->users()->attach($cashier->id);

        $this->actingAs($cashier)->withSession([ResolveCurrentOutlet::SESSION_KEY => $branch->id])
            ->post(route('cashier-shifts.store'), ['opening_cash' => 100000])
            ->assertSessionHasNoErrors();

        $shift = CashierShift::withoutOutletScope()->where('user_id', $cashier->id)->sole();
        $this->assertSame($branch->id, $shift->outlet_id);

        // The session points elsewhere, but the open shift wins.
        $this->actingAs($cashier)->withSession([ResolveCurrentOutlet::SESSION_KEY => $this->default->id])
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('currentOutlet.id', $branch->id)
                ->where('activeCashierShift.id', $shift->id));

        $this->actingAs($cashier)->post(route('outlets.switch'), ['outlet_id' => $this->default->id])
            ->assertSessionHasErrors('outlet_id');
    }

    public function test_one_open_shift_per_user_across_outlets(): void
    {
        $branch = $this->outlet('CABANG', 'Cabang');
        $cashier = $this->userWith([]);
        $service = app(CashierShiftService::class);

        $service->openShift($cashier, $cashier, 50000, null, $branch->id);

        $this->expectException(ValidationException::class);
        $service->openShift($cashier, $cashier, 50000, null, $this->default->id);
    }

    public function test_shift_lists_only_show_the_current_outlet(): void
    {
        $branch = $this->outlet('CABANG', 'Cabang');
        $service = app(CashierShiftService::class);
        $atDefault = $service->openShift($this->userWith([]), $this->superAdmin(), 10000, null, $this->default->id);
        $atBranch = $service->openShift($this->userWith([]), $this->superAdmin(), 20000, null, $branch->id);
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('cashier-shifts.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('shifts.data', fn ($shifts) => collect($shifts)->pluck('id')->all() === [$atDefault->id]));
        $this->actingAs($admin)->get(route('cashier-shifts.show', $atBranch))->assertNotFound();

        $this->actingAs($admin)->withSession([ResolveCurrentOutlet::SESSION_KEY => $branch->id])
            ->get(route('cashier-shifts.show', $atBranch))
            ->assertOk();

        // Without an outlet context (jobs, console) nothing is filtered.
        $this->assertNull(app(CurrentOutlet::class)->id());
        $this->assertSame(2, CashierShift::query()->count());
    }

    public function test_outlet_profile_override_changes_capabilities(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'fnb', ['fnb', 'retail_store']);
        $shop = $this->outlet('TOKO', 'Toko', ['business_profile' => 'retail_store']);
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('businessProfile', 'fnb')
                ->where('capabilities', fn ($codes) => collect($codes)->contains('fnb.qr_order.checkout')
                    && ! collect($codes)->contains('retail.barcode.scan')));

        $this->actingAs($admin)->withSession([ResolveCurrentOutlet::SESSION_KEY => $shop->id])
            ->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('businessProfile', 'retail_store')
                ->where('capabilities', fn ($codes) => collect($codes)->contains('retail.barcode.scan')
                    && ! collect($codes)->contains('fnb.qr_order.checkout')));
    }

    public function test_an_override_outside_the_enabled_profiles_denies_everything_at_that_outlet(): void
    {
        // Written directly: the outlet form only offers enabled profiles.
        $shop = $this->outlet('TOKO', 'Toko', ['business_profile' => 'retail_store']);
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('products.index'))->assertOk();
        $this->actingAs($admin)->withSession([ResolveCurrentOutlet::SESSION_KEY => $shop->id])
            ->get(route('products.index'))
            ->assertForbidden();
    }

    public function test_outlet_crud_is_audited_and_keeps_profile_history(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'fnb', ['fnb', 'retail_store']);
        // This test is about audit and history, not the plan cap on outlets (P6-03, PlanLimitsTest): use a plan with room.
        Subscription::query()->where('tenant_id', tenant()->getTenantKey())->update(['plan_id' => Plan::query()->where('code', 'growth')->value('id')]);
        $manager = $this->userWith(['outlets-access', 'outlets-create', 'outlets-update', 'outlets-delete']);
        $staff = $this->userWith([]);

        $this->actingAs($manager)->post(route('outlets.store'), [
            'code' => 'cab-1',
            'name' => 'Cabang Satu',
            'phone' => '0800',
            'user_ids' => [$staff->id],
        ])->assertRedirect(route('outlets.index'));

        $outlet = Outlet::query()->where('code', 'CAB-1')->sole();
        $this->assertSame([$staff->id], $outlet->users()->pluck('users.id')->all());
        $this->assertDatabaseHas('audit_logs', ['event' => 'outlet.created', 'auditable_type' => 'outlet', 'auditable_id' => $outlet->id]);

        $this->actingAs($manager)->put(route('outlets.update', $outlet), [
            'code' => 'CAB-1',
            'name' => 'Cabang Satu',
            'business_profile' => 'retail_store',
            'user_ids' => [],
        ])->assertRedirect(route('outlets.index'));

        $this->assertSame('retail_store', $outlet->fresh()->business_profile);
        $this->assertDatabaseHas('outlet_profile_histories', [
            'outlet_id' => $outlet->id, 'from_profile' => null, 'to_profile' => 'retail_store', 'changed_by' => $manager->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'outlet.updated', 'auditable_id' => $outlet->id]);

        $this->actingAs($manager)->delete(route('outlets.destroy', $outlet))->assertRedirect(route('outlets.index'));
        $this->assertDatabaseMissing('outlets', ['id' => $outlet->id]);
    }

    public function test_outlet_validation_and_default_outlet_protection(): void
    {
        $manager = $this->userWith(['outlets-access', 'outlets-create', 'outlets-update', 'outlets-delete']);

        // retail_store is not enabled for this fnb tenant.
        $this->actingAs($manager)->post(route('outlets.store'), [
            'code' => 'X', 'name' => 'X', 'business_profile' => 'retail_store',
        ])->assertSessionHasErrors('business_profile');
        $this->actingAs($manager)->post(route('outlets.store'), [
            'code' => $this->default->code, 'name' => 'Duplikat',
        ])->assertSessionHasErrors('code');

        $this->actingAs($manager)->put(route('outlets.update', $this->default), [
            'code' => $this->default->code, 'name' => $this->default->name, 'active' => false,
        ])->assertSessionHasErrors('active');
        $this->actingAs($manager)->delete(route('outlets.destroy', $this->default))->assertSessionHasErrors('outlet');

        $this->assertTrue($this->default->fresh()->active);
    }

    public function test_outlet_management_requires_permission_and_capability(): void
    {
        $this->actingAs($this->userWith(['dashboard-access']))->get(route('outlets.index'))->assertForbidden();
        $this->actingAs($this->userWith(['outlets-access']))->get(route('outlets.index'))->assertOk();
    }

    private function outlet(string $code, string $name, array $attributes = []): Outlet
    {
        return Outlet::create(['code' => $code, 'name' => $name, ...$attributes]);
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        if ($permissions !== []) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));

        return $user;
    }
}
