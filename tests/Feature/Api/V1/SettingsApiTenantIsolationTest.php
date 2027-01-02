<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Payment\Models\BankAccount;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Settings\Models\Setting;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P7-06.7 (#150): settings, users, outlets and reports never reach another tenant. Switches tenants,
 * so dedicated tenants without a wrapping transaction (like CustomerApiTenantIsolationTest).
 */
class SettingsApiTenantIsolationTest extends TestCase
{
    private const ID = 900001;

    protected ?string $tenant = null;

    protected bool $transactional = false;

    public function test_records_of_another_tenant_cannot_be_read_or_changed(): void
    {
        $this->createBareTenant('settings-api-b');
        $this->createBareTenant('settings-api-a');

        // Every record of tenant B has an id that does not exist in tenant A.
        app(TenantProfileAssigner::class)->assign($this->actingInTenant('settings-api-b'), 'retail_store');
        $id = self::ID;
        foreach ([
            new User(['name' => 'Asing', 'email' => 'asing@example.test', 'password' => 'x']),
            new Role(['name' => 'asing', 'guard_name' => 'web']),
            new Outlet(['code' => 'ASING', 'name' => 'Asing', 'active' => true]),
            new BankAccount(['bank_name' => 'Asing', 'account_number' => '1', 'account_name' => 'x', 'is_active' => true, 'sort_order' => 1]),
            new AuditLog(['event' => 'asing.dibuat', 'module' => 'asing', 'description' => 'x', 'created_at' => now()]),
            new Transaction(['outlet_id' => Outlet::default()->id, 'cashier_id' => $id, 'invoice' => 'ASING', 'cash' => 5, 'change' => 0, 'discount' => 0, 'grand_total' => 5, 'payment_method' => 'cash', 'payment_status' => 'paid']),
        ] as $record) {
            $record->forceFill(['id' => $id])->save();
        }
        Setting::set('store_name', 'Toko Asing');

        app(TenantProfileAssigner::class)->assign($this->actingInTenant('settings-api-a'), 'retail_store');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('super-admin', 'web');
        $admin = User::factory()->create()->assignRole('super-admin');
        $this->withSession($this->recentlyConfirmedSession())->actingAs($admin);

        foreach ([
            ['GET', "users/{$id}"], ['PUT', "users/{$id}", ['name' => 'x', 'email' => 'x@example.test', 'roles' => ['super-admin']]], ['DELETE', "users/{$id}"],
            ['GET', "roles/{$id}"], ['PUT', "roles/{$id}", ['name' => 'x', 'permissions' => []]], ['DELETE', "roles/{$id}"],
            ['GET', "outlets/{$id}"], ['PUT', "outlets/{$id}", ['code' => 'X', 'name' => 'x']], ['DELETE', "outlets/{$id}"],
            ['GET', "settings/bank-accounts/{$id}"], ['PUT', "settings/bank-accounts/{$id}", ['bank_name' => 'x', 'account_number' => '1', 'account_name' => 'x']],
            ['PATCH', "settings/bank-accounts/{$id}/toggle"], ['DELETE', "settings/bank-accounts/{$id}"], ['GET', "audit-logs/{$id}"],
        ] as $call) {
            $this->json($call[0], "/api/v1/{$call[1]}", $call[2] ?? [])->assertStatus(404)->assertJsonPath('code', 'not_found');
        }

        $this->putJson('/api/v1/settings/bank-accounts/order', ['order' => [$id]])->assertStatus(422);
        $this->postJson('/api/v1/outlets', ['code' => 'B', 'name' => 'B', 'user_ids' => [$id]])->assertStatus(422);
        $this->postJson('/api/v1/users', ['name' => 'x', 'email' => 'x@example.test', 'password' => 'rahasia-99', 'password_confirmation' => 'rahasia-99', 'roles' => ['asing']])->assertStatus(422);
        $this->putJson('/api/v1/settings/store', ['store_name' => 'Toko A', 'store_address' => 'x'])->assertOk();

        foreach (['users', 'roles', 'outlets', 'settings/bank-accounts', 'audit-logs', 'audit-logs/options', 'outlets/options', 'roles/options', 'reports/options', 'dashboard?outlet=all', 'reports/sales/transactions?outlet=all'] as $path) {
            $this->assertStringNotContainsStringIgnoringCase('asing', $this->getJson("/api/v1/{$path}")->assertOk()->getContent(), $path);
        }
        $this->getJson('/api/v1/reports/sales?outlet=all')->assertOk()->assertJsonPath('data.revenue_total', 0);

        $this->actingInTenant('settings-api-b');
        $this->assertSame(
            ['Asing', 'asing', 'Asing', 'Asing', true, 'Toko Asing'],
            [User::findOrFail($id)->name, Role::findOrFail($id)->name, Outlet::findOrFail($id)->name, BankAccount::findOrFail($id)->bank_name, BankAccount::findOrFail($id)->is_active, Setting::get('store_name')]
        );
    }
}
