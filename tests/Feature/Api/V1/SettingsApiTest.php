<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Payment\Models\BankAccount;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Shared\Capabilities\PlanLimits;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** P7-06.7 (#150): settings, outlets, users, roles, the audit log and the subscription over /api/v1. */
class SettingsApiTest extends TestCase
{
    private const PERMISSIONS = [
        'dashboard-access', 'settings-access', 'settings-update', 'payment-settings-access', 'payment-settings-update', 'audit-logs-access', 'permissions-access',
        'outlets-access', 'outlets-create', 'outlets-update', 'outlets-delete', 'users-access', 'users-create', 'users-update', 'users-delete',
        'roles-access', 'roles-create', 'roles-update', 'roles-delete',
    ];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->user = User::factory()->create()->givePermissionTo(self::PERMISSIONS);
        $this->withSession($this->recentlyConfirmedSession())->actingAs($this->user);
    }

    public function test_store_profile_target_and_loyalty_are_changed(): void
    {
        Storage::fake('public');
        $profile = ['store_name' => 'Toko A', 'store_address' => 'Jl. Uji 1', 'store_city' => 'Bandung'];

        $this->put('/api/v1/settings/store', [...$profile, 'store_logo' => UploadedFile::fake()->image('logo.png')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.store_name', 'Toko A')->assertJsonPath('data.store_city', 'Bandung');
        $logo = $this->getJson('/api/v1/settings/store')->assertOk()->json('data.store_logo_url');
        $this->assertNotNull($logo);
        // A change without a logo keeps the logo.
        $this->putJson('/api/v1/settings/store', [...$profile, 'store_name' => 'Toko B'])->assertOk()->assertJsonPath('data.store_logo_url', $logo);
        $this->putJson('/api/v1/settings/store', [])->assertStatus(422)->assertJsonStructure(['errors' => ['store_name', 'store_address']]);

        $this->putJson('/api/v1/settings/target', ['monthly_sales_target' => 2500000])->assertOk()->assertJsonPath('data.monthly_sales_target', 2500000);

        $loyalty = ['enable_earn' => true, 'enable_redeem' => false, 'earn_rate_amount' => 5000, 'redeem_point_value' => 50, 'tiers' => ['regular' => 0, 'silver' => 10, 'gold' => 20, 'platinum' => 30]];
        $this->putJson('/api/v1/settings/loyalty', $loyalty)->assertOk()->assertJsonPath('data.earn_rate_amount', 5000)->assertJsonPath('data.enable_redeem', false);
        $this->putJson('/api/v1/settings/loyalty', [...$loyalty, 'tiers' => ['regular' => 0, 'silver' => 30, 'gold' => 20, 'platinum' => 30]])->assertStatus(422)->assertJsonStructure(['errors' => ['tiers']]);
        $this->getJson('/api/v1/settings/loyalty')->assertOk()->assertJsonPath('data.tiers.1.key', 'silver');
    }

    public function test_gateway_secrets_are_written_and_never_read_back(): void
    {
        $secrets = ['midtrans_server_key' => 'SB-Mid-server-RAHASIA1', 'xendit_secret_key' => 'xnd-secret-RAHASIA2', 'xendit_callback_token' => 'token-RAHASIA3'];
        $data = ['default_gateway' => 'midtrans', 'midtrans_enabled' => true, 'midtrans_client_key' => 'client-1', 'xendit_enabled' => true, 'xendit_public_key' => 'public-1'];

        $this->putJson('/api/v1/settings/payments', $data)->assertStatus(422)->assertJsonStructure(['errors' => ['midtrans_server_key']]);
        $responses = [
            $this->putJson('/api/v1/settings/payments', [...$data, ...$secrets])->assertOk(),
            $this->getJson('/api/v1/settings/payments')->assertOk(),
            // Without the secrets the stored ones stay.
            $this->putJson('/api/v1/settings/payments', $data)->assertOk(),
            $this->getJson('/api/v1/audit-logs/'.AuditLog::where('event', 'payment.setting.updated')->value('id'))->assertOk(),
        ];

        foreach ($responses as $response) {
            foreach ($secrets as $secret) {
                $this->assertStringNotContainsString($secret, $response->getContent());
                $this->assertStringNotContainsString(substr($secret, -4), $response->getContent());
            }
        }
        $this->assertSame(['configured' => true, 'managed_by_environment' => false], $responses[2]->json('data.secrets.midtrans_server_key'));
        $this->assertSame($secrets, PaymentSetting::sole()->only(array_keys($secrets)));
    }

    public function test_bank_transfer_can_be_the_default_and_an_env_secret_leaves_the_stored_one_intact(): void
    {
        // Both failed on the dashboard as well: refused, and encrypted once more at every save.
        PaymentSetting::query()->delete();
        PaymentSetting::create(['default_gateway' => 'cash', 'midtrans_server_key' => 'dari-database']);
        config(['services.midtrans.server_key' => 'dari-env']);

        $this->putJson('/api/v1/settings/payments', ['default_gateway' => 'bank_transfer', 'bank_transfer_enabled' => false])->assertStatus(422)->assertJsonStructure(['errors' => ['default_gateway']]);
        $this->putJson('/api/v1/settings/payments', ['default_gateway' => 'bank_transfer', 'bank_transfer_enabled' => true])
            ->assertOk()->assertJsonPath('data.default_gateway', 'bank_transfer')->assertJsonPath('data.secrets.midtrans_server_key.managed_by_environment', true);

        $this->assertSame('dari-database', PaymentSetting::sole()->midtrans_server_key);
    }

    public function test_bank_accounts_are_managed(): void
    {
        $data = ['bank_name' => 'BCA', 'account_number' => '12345678', 'account_name' => 'Toko'];
        $first = $this->postJson('/api/v1/settings/bank-accounts', $data)->assertCreated()->assertJsonPath('data.is_active', true)->json('data.id');
        $second = $this->postJson('/api/v1/settings/bank-accounts', [...$data, 'bank_name' => 'BNI'])->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/settings/bank-accounts/{$first}/toggle")->assertOk()->assertJsonPath('data.is_active', false);
        // Leaving is_active out of a change does not switch the account on or off.
        $this->putJson("/api/v1/settings/bank-accounts/{$first}", [...$data, 'account_name' => 'Toko B'])->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.account_name', 'Toko B');
        $this->putJson('/api/v1/settings/bank-accounts/order', ['order' => [$second, $first]])->assertNoContent();
        $this->assertSame([$second, $first], collect($this->getJson('/api/v1/settings/bank-accounts')->assertOk()->json('data'))->pluck('id')->intersect([$first, $second])->values()->all());

        Transaction::create(['cashier_id' => $this->user->id, 'bank_account_id' => $first, 'invoice' => 'T-1', 'cash' => 1, 'change' => 0, 'discount' => 0, 'grand_total' => 1, 'payment_method' => 'bank_transfer', 'payment_status' => 'paid']);
        $this->deleteJson("/api/v1/settings/bank-accounts/{$first}")->assertStatus(422)->assertJsonStructure(['errors' => ['bank_account']]);
        $this->from('/dashboard')->delete("/dashboard/settings/bank-accounts/{$first}")->assertSessionHas('error');
        $this->deleteJson("/api/v1/settings/bank-accounts/{$second}")->assertNoContent();
        $this->assertSame([$first], BankAccount::whereKey([$first, $second])->pluck('id')->all());
        $this->assertStringNotContainsString('12345678', AuditLog::where('module', 'bank_accounts')->get()->toJson());
    }

    public function test_outlets_are_managed(): void
    {
        $id = $this->postJson('/api/v1/outlets', ['code' => 'cbg', 'name' => 'Cabang', 'active' => false, 'user_ids' => [$this->user->id]])
            ->assertCreated()->assertJsonPath('data.code', 'CBG')->assertJsonPath('data.users_count', 1)->json('data.id');

        // What a change leaves out stays: the users, and an inactive outlet stays inactive.
        $this->putJson("/api/v1/outlets/{$id}", ['code' => 'CBG', 'name' => 'Cabang 2'])->assertOk()
            ->assertJsonPath('data.name', 'Cabang 2')->assertJsonPath('data.active', false)->assertJsonPath('data.user_ids', [$this->user->id]);
        $this->putJson("/api/v1/outlets/{$id}", ['code' => 'CBG', 'name' => 'Cabang 2', 'user_ids' => []])->assertOk()->assertJsonPath('data.user_ids', []);

        $this->getJson('/api/v1/outlets')->assertOk()->assertJsonPath('data.0.is_default', true);
        $this->getJson('/api/v1/outlets/options')->assertOk()->assertJsonStructure(['data' => ['users', 'business_profiles']]);
        $this->deleteJson('/api/v1/outlets/'.Outlet::default()->id)->assertStatus(422);
        $this->deleteJson("/api/v1/outlets/{$id}")->assertNoContent();
        $this->getJson("/api/v1/outlets/{$id}")->assertNotFound();
        $this->assertSame(4, AuditLog::where('module', 'outlets')->count());
    }

    public function test_users_and_roles_are_managed(): void
    {
        $role = $this->postJson('/api/v1/roles', ['name' => 'gudang', 'permissions' => ['dashboard-access', 'audit-logs-access']])
            ->assertCreated()->assertJsonPath('data.permissions', ['audit-logs-access', 'dashboard-access'])->json('data.id');
        $this->putJson("/api/v1/roles/{$role}", ['name' => 'gudang', 'permissions' => ['dashboard-access']])->assertOk()->assertJsonPath('data.permissions', ['dashboard-access']);
        $this->postJson('/api/v1/roles', ['name' => 'x', 'permissions' => ['tidak-ada']])->assertStatus(422)->assertJsonStructure(['errors' => ['permissions.0']]);

        $data = ['name' => 'Gita', 'email' => 'gita@example.test', 'password' => 'rahasia-99', 'password_confirmation' => 'rahasia-99', 'roles' => ['gudang']];
        $id = $this->postJson('/api/v1/users', $data)->assertCreated()->assertJsonPath('data.roles', ['gudang'])->assertJsonMissingPath('data.password')->json('data.id');
        $password = User::findOrFail($id)->password;
        $this->postJson('/api/v1/users', $data)->assertStatus(422)->assertJsonStructure(['errors' => ['email']]);
        $this->putJson("/api/v1/users/{$id}", ['name' => 'Gita B', 'email' => 'gita@example.test', 'roles' => ['gudang']])->assertOk()->assertJsonPath('data.name', 'Gita B');
        $this->assertSame($password, User::findOrFail($id)->password);

        $this->getJson('/api/v1/users?search=GITA')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson("/api/v1/users/{$id}")->assertOk()->assertJsonPath('data.email', 'gita@example.test');
        $this->getJson("/api/v1/users/{$id},{$this->user->id}")->assertNotFound();
        $this->getJson("/api/v1/roles/{$role}")->assertOk()->assertJsonPath('data.users_count', 1)->assertJsonPath('data.locked', false);
        $this->getJson('/api/v1/roles/options')->assertOk()->assertJsonFragment(['id' => $role, 'name' => 'gudang']);
        $this->getJson('/api/v1/permissions?search=roles-')->assertOk()->assertJsonFragment(['name' => 'roles-access']);

        $super = Role::findOrCreate('super-admin', 'web');
        $this->putJson("/api/v1/roles/{$super->id}", ['name' => 'x', 'permissions' => []])->assertForbidden()->assertJsonPath('code', 'forbidden');

        $this->deleteJson("/api/v1/users/{$id}")->assertNoContent();
        $this->deleteJson("/api/v1/roles/{$role}")->assertNoContent();
    }

    public function test_the_plan_limits_users_and_outlets(): void
    {
        $this->app->instance(PlanLimits::class, new class implements PlanLimits
        {
            public function limit(string $key): ?int
            {
                return 1;
            }

            public function ensureWithin(string $key, int $current, string $label, string $field): void
            {
                throw_if($current >= 1, ValidationException::withMessages([$field => 'Batas paket.']));
            }
        });
        Role::findOrCreate('kosong', 'web');

        $this->postJson('/api/v1/users', ['name' => 'A', 'email' => 'a@example.test', 'password' => 'rahasia-99', 'password_confirmation' => 'rahasia-99', 'roles' => ['kosong']])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['email']]);
        $this->postJson('/api/v1/outlets', ['code' => 'B', 'name' => 'B'])->assertStatus(422)->assertJsonStructure(['errors' => ['name']]);
        // Also by switching an inactive outlet on.
        $inactive = Outlet::create(['code' => 'C', 'name' => 'C', 'active' => false]);
        $this->putJson("/api/v1/outlets/{$inactive->id}", ['code' => 'C', 'name' => 'C', 'active' => true])->assertStatus(422);
        $this->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('data.limits.users', 1)->assertJsonPath('data.can_see_invoice', false)->assertJsonPath('data.invoice', null);
        $this->assertSame(1, Outlet::where('active', true)->count());
    }

    public function test_the_audit_log_is_filtered(): void
    {
        $this->putJson('/api/v1/settings/store', ['store_name' => 'Toko A', 'store_address' => 'x'])->assertOk();

        $id = $this->getJson('/api/v1/audit-logs?module=store_settings&search=PROFIL&date_from='.now()->toDateString())->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.user.id', $this->user->id)->assertJsonMissingPath('data.0.before')->json('data.0.id');
        $this->getJson("/api/v1/audit-logs/{$id}")->assertOk()->assertJsonPath('data.after.store_name', 'Toko A');
        $this->getJson('/api/v1/audit-logs/options')->assertOk()->assertJsonFragment(['store_settings']);
        $this->getJson('/api/v1/audit-logs?date_from=2027-02-01&date_to=2027-01-01')->assertStatus(422)->assertJsonStructure(['errors' => ['date_to']]);
    }

    public function test_every_action_needs_its_permission_and_a_password_confirmation(): void
    {
        $reads = ['settings/store', 'settings/target', 'settings/loyalty', 'settings/payments', 'settings/bank-accounts', 'outlets', 'outlets/options', 'users', 'roles', 'roles/options', 'permissions', 'audit-logs', 'audit-logs/options', 'dashboard'];
        $guarded = [['PUT', 'settings/payments'], ['POST', 'settings/bank-accounts'], ['PUT', 'settings/bank-accounts/order'], ['POST', 'users'], ['PUT', "users/{$this->user->id}"], ['DELETE', "users/{$this->user->id}"], ['POST', 'roles']];

        $this->withSession(['auth.password_confirmed_at' => 0]);
        foreach ($guarded as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}")->assertStatus(423)->assertJsonPath('code', 'password_confirmation_required');
        }

        $this->actingAs(User::factory()->create());
        foreach ([...array_map(fn ($path) => ['GET', $path], $reads), ...$guarded, ['PUT', 'settings/store'], ['PUT', 'settings/target'], ['PUT', 'settings/loyalty'], ['POST', 'outlets']] as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}")->assertForbidden()->assertJsonPath('code', 'forbidden');
        }
        $this->getJson('/api/v1/subscription')->assertOk();
    }
}
