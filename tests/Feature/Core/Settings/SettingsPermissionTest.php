<?php

namespace Tests\Feature\Core\Settings;

use App\Domain\Core\Settings\Models\Setting;
use App\Models\User;
use Database\Seeders\Tenant\PermissionSeeder;
use Database\Seeders\Tenant\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P6-09 (#110): store profile, loyalty and sales target settings were guarded only by
 * dashboard-access, which the cashier role has, so a cashier could change them. They now
 * need settings-access (view) and settings-update (change).
 *
 * The isolation test switches tenants, so no wrapping transaction and dedicated tenants
 * (same reasoning as QueueDisplayCrossTenantTest); role names are unique per test.
 */
class SettingsPermissionTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    private const PAGES = ['settings.target', 'settings.store', 'settings.loyalty'];

    private const UPDATES = ['settings.target.update', 'settings.store.update', 'settings.loyalty.update'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createBareTenant('settings-b');
        $this->createBareTenant('settings-a');
        $this->actingInTenant('settings-a');
        Permission::findOrCreate('dashboard-access', 'web');
        $this->forgetPermissions();
    }

    public function test_a_cashier_can_neither_open_nor_change_the_settings(): void
    {
        Setting::set('monthly_sales_target', 1000000, 'Target penjualan bulanan');
        $cashier = $this->userWith(['dashboard-access']);

        foreach (self::PAGES as $route) {
            $this->actingAs($cashier)->get(route($route))->assertForbidden();
        }

        foreach (self::UPDATES as $route) {
            $this->actingAs($cashier)->post(route($route), ['monthly_sales_target' => 1])->assertForbidden();
        }

        $this->assertEquals(1000000, Setting::where('key', 'monthly_sales_target')->value('value'));
    }

    public function test_settings_access_opens_the_pages_but_does_not_allow_changes(): void
    {
        $viewer = $this->userWith(['settings-access']);

        foreach (self::PAGES as $route) {
            $this->actingAs($viewer)->get(route($route))->assertOk();
        }

        foreach (self::UPDATES as $route) {
            $this->actingAs($viewer)->post(route($route), ['monthly_sales_target' => 1])->assertForbidden();
        }
    }

    public function test_settings_update_changes_the_sales_target(): void
    {
        $admin = $this->userWith(['settings-access', 'settings-update']);

        $this->actingAs($admin)
            ->post(route('settings.target.update'), ['monthly_sales_target' => 2500000])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertEquals(2500000, Setting::where('key', 'monthly_sales_target')->value('value'));
    }

    public function test_seeded_roles_give_the_settings_to_admins_but_not_to_the_cashier(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->forgetPermissions();

        $cashier = Role::findByName('cashier', 'web');
        $this->assertFalse($cashier->hasPermissionTo('settings-access'));
        $this->assertFalse($cashier->hasPermissionTo('settings-update'));

        $settingsRole = Role::findByName('settings-access', 'web');
        $this->assertEqualsCanonicalizing(['settings-access', 'settings-update'], $settingsRole->permissions->pluck('name')->all());
        $this->assertTrue(Role::findByName('super-admin', 'web')->hasPermissionTo('settings-update'));
    }

    public function test_the_migration_keeps_access_for_existing_roles_except_the_cashier(): void
    {
        $manager = Role::create(['name' => 'manager-'.Str::random(6), 'guard_name' => 'web']);
        $manager->givePermissionTo('dashboard-access');
        $cashier = Role::findOrCreate('cashier', 'web');
        $cashier->givePermissionTo('dashboard-access');
        $unrelated = Role::create(['name' => 'gudang-'.Str::random(6), 'guard_name' => 'web']);

        DB::table('permissions')->whereIn('name', ['settings-access', 'settings-update'])->delete();
        (require database_path('migrations/tenant/2026_12_27_000001_add_settings_permissions.php'))->up();
        (require database_path('migrations/tenant/2026_12_27_000001_add_settings_permissions.php'))->up();
        $this->forgetPermissions();

        $this->assertTrue($manager->fresh()->hasPermissionTo('settings-access'));
        $this->assertTrue($manager->fresh()->hasPermissionTo('settings-update'));
        $this->assertFalse($cashier->fresh()->hasPermissionTo('settings-access'));
        $this->assertFalse($unrelated->fresh()->hasPermissionTo('settings-access'));
        $this->assertSame(2, Permission::whereIn('name', ['settings-access', 'settings-update'])->count());
    }

    public function test_changing_the_target_in_one_tenant_leaves_the_other_alone(): void
    {
        $this->actingInTenant('settings-b');
        Setting::set('monthly_sales_target', 777, 'Target penjualan bulanan');

        $this->actingInTenant('settings-a');
        $this->actingAs($this->userWith(['settings-access', 'settings-update']))
            ->post(route('settings.target.update'), ['monthly_sales_target' => 999])
            ->assertSessionHasNoErrors();

        $this->assertEquals(999, Setting::where('key', 'monthly_sales_target')->value('value'));
        $this->actingInTenant('settings-b');
        $this->assertEquals(777, Setting::where('key', 'monthly_sales_target')->value('value'));
    }

    /** @param list<string> $permissions */
    private function userWith(array $permissions): User
    {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->forgetPermissions();

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function forgetPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
