<?php

namespace Tests\Feature\Authorization;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Transaction;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** P7-06.7 (#150): managing users or roles is not a way to more access, on the dashboard and over /api/v1. */
class AccessEscalationTest extends TestCase
{
    private const MANAGE = ['dashboard-access', 'users-access', 'users-create', 'users-update', 'users-delete', 'roles-access', 'roles-create', 'roles-update', 'roles-delete'];

    private User $manager;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([...self::MANAGE, 'profits-access'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        Role::findOrCreate('super-admin', 'web');
        Role::findOrCreate('kasir-uji', 'web')->syncPermissions(['dashboard-access']);
        Role::findOrCreate('laba-uji', 'web')->syncPermissions(['profits-access']);

        $this->owner = User::factory()->create(['name' => 'Pemilik'])->assignRole('super-admin');
        $this->manager = User::factory()->create(['name' => 'Manajer'])->givePermissionTo(self::MANAGE);
        $this->manager->assignRole('kasir-uji');
        $this->withSession($this->recentlyConfirmedSession())->actingAs($this->manager);
    }

    public static function surfaces(): array
    {
        return ['dashboard' => ['/dashboard', 'selectedRoles', 'selectedPermission'], 'api' => ['/api/v1', 'roles', 'permissions']];
    }

    #[DataProvider('surfaces')]
    public function test_only_a_super_admin_makes_or_touches_a_super_admin(string $base, string $roles): void
    {
        $update = fn (User $user, array $names) => $this->putJson("{$base}/users/{$user->id}", ['name' => $user->name, 'email' => $user->email, $roles => $names]);

        $update($this->manager, ['kasir-uji', 'super-admin'])->assertStatus(422)->assertJsonStructure(['errors' => [$roles]]);
        $this->postJson("{$base}/users", ['name' => 'X', 'email' => 'x@example.test', 'password' => 'rahasia-99', 'password_confirmation' => 'rahasia-99', $roles => ['super-admin']])->assertStatus(422);
        $this->putJson("{$base}/users/{$this->owner->id}", ['name' => 'X', 'email' => $this->owner->email, 'password' => 'diambil-alih', 'password_confirmation' => 'diambil-alih', $roles => ['super-admin']])->assertForbidden();
        $this->deleteJson("{$base}/users/{$this->owner->id}")->assertForbidden();

        $this->assertFalse($this->manager->fresh()->isSuperAdmin());
        $this->assertSame('Pemilik', $this->owner->fresh()->name);
        $this->assertDatabaseMissing('users', ['email' => 'x@example.test']);

        $this->actingAs($this->owner);
        $this->assertContains($update($this->manager, ['super-admin'])->status(), [200, 302]);
        $this->assertTrue($this->manager->fresh()->isSuperAdmin());
    }

    #[DataProvider('surfaces')]
    public function test_nobody_gives_a_permission_they_do_not_have(string $base, string $roles, string $permissions): void
    {
        $role = Role::findByName('kasir-uji', 'web');
        $this->putJson("{$base}/roles/{$role->id}", ['name' => 'kasir-uji', $permissions => ['dashboard-access', 'profits-access']])->assertStatus(422)->assertJsonStructure(['errors' => [$permissions]]);
        $this->postJson("{$base}/roles", ['name' => 'baru-uji', $permissions => ['profits-access']])->assertStatus(422);
        $this->putJson("{$base}/users/{$this->manager->id}", ['name' => 'Manajer', 'email' => $this->manager->email, $roles => ['laba-uji']])->assertStatus(422);
        $this->assertFalse($this->manager->fresh()->can('profits-access'));
        $this->assertDatabaseMissing('roles', ['name' => 'baru-uji']);

        // A role that already has more keeps it when someone else renames it.
        $strong = Role::findByName('laba-uji', 'web');
        $this->assertContains($this->putJson("{$base}/roles/{$strong->id}", ['name' => 'laba-baru', $permissions => ['profits-access', 'dashboard-access']])->status(), [200, 302]);
        $this->assertSame('laba-baru', $strong->fresh()->name);

        // Less access is always possible, also for oneself.
        $this->assertContains($this->putJson("{$base}/roles/{$role->id}", ['name' => 'kasir-uji', $permissions => []])->status(), [200, 302]);
        $this->assertCount(0, $role->fresh()->permissions);
    }

    #[DataProvider('surfaces')]
    public function test_the_last_super_admin_stays(string $base, string $roles): void
    {
        $this->actingAs($this->owner);
        $demote = ['name' => 'Pemilik', 'email' => $this->owner->email, $roles => ['kasir-uji']];

        $this->putJson("{$base}/users/{$this->owner->id}", $demote)->assertStatus(422)->assertJsonStructure(['errors' => [$roles]]);
        $this->deleteJson("{$base}/users/{$this->owner->id}");
        $this->from('/dashboard/profile')->delete('/dashboard/profile', ['password' => 'password'])->assertSessionHasErrors('password');
        $this->assertAuthenticatedAs($this->owner);
        $this->assertTrue($this->owner->fresh()->isSuperAdmin());

        User::factory()->create()->assignRole('super-admin');
        $this->assertContains($this->putJson("{$base}/users/{$this->owner->id}", $demote)->status(), [200, 302]);
        $this->assertFalse($this->owner->fresh()->isSuperAdmin());
    }

    public function test_a_role_in_use_and_a_user_with_history_are_kept(): void
    {
        $role = Role::findByName('kasir-uji', 'web');
        $this->deleteJson("/api/v1/roles/{$role->id}")->assertStatus(422)->assertJsonStructure(['errors' => ['role']]);
        $this->from('/dashboard/roles')->delete("/dashboard/roles/{$role->id}")->assertRedirect('/dashboard/roles')->assertSessionHas('error');
        $this->assertTrue($this->manager->fresh()->can('dashboard-access'));

        $seller = User::factory()->create(['name' => 'Penjual']);
        Transaction::create(['cashier_id' => $seller->id, 'invoice' => 'T-1', 'cash' => 1, 'change' => 0, 'discount' => 0, 'grand_total' => 1, 'payment_method' => 'cash', 'payment_status' => 'paid']);
        $opener = User::factory()->create(['name' => 'Pembuka']);
        $shift = CashierShift::create(['outlet_id' => Outlet::default()->id, 'user_id' => $opener->id, 'opened_by' => $opener->id, 'opened_at' => now(), 'opening_cash' => 0, 'status' => 'open']);
        $free = User::factory()->create();

        foreach ([$seller, $opener] as $user) {
            $this->deleteJson("/api/v1/users/{$user->id}")->assertStatus(422)->assertJsonStructure(['errors' => ['user']]);
            // The dashboard answered 500 for the sales, and deleted the shifts.
            $this->from('/dashboard/users')->delete("/dashboard/users/{$free->id},{$user->id}")->assertRedirect('/dashboard/users')->assertSessionHas('error');
        }
        $this->assertSame(3, User::whereKey([$seller->id, $opener->id, $free->id])->count());
        $this->assertNotNull($shift->fresh());

        $free->assignRole('laba-uji');
        $this->deleteJson("/api/v1/users/{$free->id}")->assertNoContent();
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $free->id]);
        $this->deleteJson('/api/v1/roles/'.Role::findByName('laba-uji', 'web')->id)->assertNoContent();
    }

    public function test_an_unknown_role_is_refused_instead_of_failing(): void
    {
        $this->actingAs($this->owner)->putJson("/dashboard/users/{$this->manager->id}", ['name' => 'M', 'email' => $this->manager->email, 'selectedRoles' => ['tidak-ada']])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['selectedRoles.0']]);
    }
}
