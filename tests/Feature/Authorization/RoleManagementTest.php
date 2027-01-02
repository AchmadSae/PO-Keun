<?php

namespace Tests\Feature\Authorization;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P6-07 (#108): creating and updating roles used a RoleRequest class that did not exist,
 * so POST/PUT /dashboard/roles always answered 500.
 *
 * Switches tenants in the isolation test, so no wrapping transaction and dedicated tenants
 * (same reasoning as QueueDisplayCrossTenantTest); names are unique per test.
 */
class RoleManagementTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    private const PERMISSIONS = ['roles-access', 'roles-create', 'roles-update', 'roles-delete', 'dashboard-access', 'reports-access'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createBareTenant('roles-b');
        $this->createBareTenant('roles-a');
        $this->actingInTenant('roles-a');
        $this->seedPermissions();
    }

    public function test_admin_creates_a_role_with_permission_ids(): void
    {
        $name = 'Supervisor '.Str::random(6);
        $ids = Permission::whereIn('name', ['dashboard-access', 'reports-access'])->pluck('id')->all();

        $this->asAdmin()->post(route('roles.store'), [
            'name' => $name,
            'selectedPermission' => $ids,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $role = Role::findByName($name, 'web');
        $this->assertEqualsCanonicalizing(['dashboard-access', 'reports-access'], $role->permissions->pluck('name')->all());
        $this->assertTrue(AuditLog::where('event', 'role.created')->where('auditable_id', $role->id)->exists());
    }

    public function test_admin_creates_a_role_with_permission_names(): void
    {
        $name = 'Gudang '.Str::random(6);

        $this->asAdmin()->post(route('roles.store'), [
            'name' => $name,
            'selectedPermission' => ['dashboard-access'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['dashboard-access'], Role::findByName($name, 'web')->permissions->pluck('name')->all());
    }

    public function test_admin_renames_a_role_and_replaces_its_permissions(): void
    {
        $role = Role::create(['name' => 'Lama '.Str::random(6), 'guard_name' => 'web']);
        $role->givePermissionTo('dashboard-access');
        $newName = 'Baru '.Str::random(6);

        $this->asAdmin()->put(route('roles.update', $role), [
            'name' => $newName,
            'selectedPermission' => [Permission::findByName('reports-access', 'web')->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $role->refresh();
        $this->assertSame($newName, $role->name);
        $this->assertSame(['reports-access'], $role->permissions->pluck('name')->all());
        $this->assertTrue(AuditLog::where('event', 'role.permission_changed')->where('auditable_id', $role->id)->exists());
    }

    public function test_update_keeps_its_own_name(): void
    {
        $role = Role::create(['name' => 'Tetap '.Str::random(6), 'guard_name' => 'web']);

        $this->asAdmin()->put(route('roles.update', $role), [
            'name' => $role->name,
            'selectedPermission' => [],
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_invalid_input_is_rejected(): void
    {
        $taken = Role::create(['name' => 'Ada '.Str::random(6), 'guard_name' => 'web']);

        $this->asAdmin()->post(route('roles.store'), ['name' => '', 'selectedPermission' => []])
            ->assertSessionHasErrors('name');
        $this->asAdmin()->post(route('roles.store'), ['name' => $taken->name, 'selectedPermission' => []])
            ->assertSessionHasErrors('name');
        $this->asAdmin()->post(route('roles.store'), ['name' => 'X '.Str::random(6), 'selectedPermission' => ['tidak-ada']])
            ->assertSessionHasErrors('selectedPermission.0');
        $this->asAdmin()->post(route('roles.store'), ['name' => 'Y '.Str::random(6), 'selectedPermission' => [999999]])
            ->assertSessionHasErrors('selectedPermission.0');
        $this->asAdmin()->post(route('roles.store'), ['name' => 'Z '.Str::random(6)])
            ->assertSessionHasErrors('selectedPermission');

        $this->assertSame(0, Role::where('name', 'like', 'X %')->orWhere('name', 'like', 'Y %')->orWhere('name', 'like', 'Z %')->count());
    }

    public function test_super_admin_role_cannot_be_changed_or_deleted(): void
    {
        $superAdmin = Role::findOrCreate('super-admin', 'web');

        $this->asAdmin()->put(route('roles.update', $superAdmin), [
            'name' => 'bukan-super-admin',
            'selectedPermission' => [],
        ])->assertForbidden();

        $this->asAdmin()->delete(route('roles.destroy', $superAdmin))->assertForbidden();

        $this->assertTrue(Role::where('id', $superAdmin->id)->where('name', 'super-admin')->exists());
    }

    public function test_roles_stay_inside_their_own_tenant(): void
    {
        $this->actingInTenant('roles-b');
        $foreign = Role::create(['name' => 'Asing '.Str::random(6), 'guard_name' => 'web']);
        $foreignName = $foreign->name;

        $this->actingInTenant('roles-a');
        $this->seedPermissions();
        $created = 'Lokal '.Str::random(6);
        $this->asAdmin()->post(route('roles.store'), ['name' => $created, 'selectedPermission' => []])
            ->assertSessionHasNoErrors();

        // Tenant A's role list never shows tenant B's role.
        $this->asAdmin()->get(route('roles.index'))
            ->assertOk()
            ->assertDontSee($foreignName)
            ->assertSee($created);

        $this->actingInTenant('roles-b');
        $this->assertTrue(Role::where('name', $foreignName)->exists());
        $this->assertFalse(Role::where('name', $created)->exists());
    }

    private function seedPermissions(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function asAdmin(): static
    {
        $user = User::factory()->create();
        // Roles can only get permissions their maker has (#150).
        $user->givePermissionTo(self::PERMISSIONS);

        return $this->withSession($this->recentlyConfirmedSession())->actingAs($user);
    }
}
