<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Models\Domain;
use App\Domain\Platform\Models\PlatformAuditEvent;
use App\Domain\Platform\Models\ProvisioningRun;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Models\TenantProfile;
use App\Domain\Platform\Provisioning\ProvisioningException;
use App\Domain\Platform\Provisioning\ProvisioningRequest;
use App\Domain\Platform\Provisioning\TenantProvisioner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** TEN-001 / TEN-002 / TEN-003: validated, idempotent, resumable provisioning. */
class TenantProvisioningTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false; // provisioning creates real databases

    public static function invalidSlugs(): array
    {
        return [
            'too short' => ['ab'],
            'uppercase' => ['Toko'],
            'starts with digit' => ['1toko'],
            'underscore' => ['toko_a'],
            'trailing hyphen' => ['toko-'],
            'too long' => [str_repeat('a', 31)],
            'reserved www' => ['www'],
            'reserved admin' => ['admin'],
            'reserved platform' => ['platform'],
        ];
    }

    /** @dataProvider invalidSlugs */
    public function test_invalid_or_reserved_slug_is_rejected_before_side_effects(string $slug): void
    {
        $before = [Tenant::count(), ProvisioningRun::count(), Domain::count()];

        try {
            app(TenantProvisioner::class)->provision($this->request($slug));
            $this->fail('Expected ProvisioningException');
        } catch (ProvisioningException) {
            // expected
        }

        $this->assertSame($before, [Tenant::count(), ProvisioningRun::count(), Domain::count()]);
    }

    public function test_duplicate_slug_is_rejected(): void
    {
        $this->expectException(ProvisioningException::class);
        $this->expectExceptionMessage('sudah ada');

        app(TenantProvisioner::class)->provision($this->request('test-a'));
    }

    public function test_provisions_database_baseline_and_one_time_admin(): void
    {
        $result = app(TenantProvisioner::class)->provision($this->request('prov-ok', plan: null));

        $tenant = $result->tenant;
        $this->assertSame(Tenant::STATUS_ACTIVE, $tenant->status);
        $this->assertSame('pos_test_t_prov_ok', $tenant->database()->getName());
        $this->assertTrue($tenant->database()->manager()->databaseExists('pos_test_t_prov_ok'));
        $this->assertSame('prov-ok.localhost', $result->domain);
        $this->assertSame(ProvisioningRun::STATUS_COMPLETED, $result->run->status);
        $this->assertNotEmpty($result->adminPassword);
        $this->assertTrue(PlatformAuditEvent::where('event', 'tenant.provisioned')->where('tenant_id', 'prov-ok')->exists());

        // Secrets never stored in central metadata.
        $this->assertStringNotContainsString($result->adminPassword, json_encode($result->run->toArray()));

        $tenant->run(function () use ($result) {
            $admin = User::where('email', 'owner@example.test')->firstOrFail();
            $this->assertTrue($admin->must_change_password);
            $this->assertTrue(Hash::check($result->adminPassword, $admin->password));
            $this->assertTrue($admin->hasRole('super-admin'));
            $this->assertTrue(Role::where('name', 'cashier')->exists());
        });
    }

    public function test_failed_run_resumes_without_duplicates(): void
    {
        $provisioner = app(TenantProvisioner::class);
        $provisioner->beforeStep = function (string $step) {
            if ($step === 'seed_baseline') {
                throw new RuntimeException('simulated outage');
            }
        };

        try {
            $provisioner->provision($this->request('prov-resume'));
            $this->fail('Expected failure');
        } catch (RuntimeException $e) {
            $this->assertSame('simulated outage', $e->getMessage());
        }

        $run = ProvisioningRun::where('tenant_id', 'prov-resume')->sole();
        $this->assertSame(ProvisioningRun::STATUS_FAILED, $run->status);
        $this->assertSame('profile', $run->last_step);
        $this->assertSame(Tenant::STATUS_PROVISIONING, Tenant::find('prov-resume')->status);

        // A fresh provision of the same slug is refused; resume is the way forward.
        try {
            app(TenantProvisioner::class)->provision($this->request('prov-resume'));
            $this->fail('Expected duplicate rejection');
        } catch (ProvisioningException $e) {
            $this->assertSame('duplicate_slug', $e->errorCode);
        }

        $result = app(TenantProvisioner::class)->resume('prov-resume');

        $this->assertSame(['seed_baseline', 'admin', 'sample_data', 'subscription', 'activate'], $result->completedSteps);
        $this->assertSame(Tenant::STATUS_ACTIVE, $result->tenant->status);
        $this->assertSame(2, $result->run->attempts);
        $this->assertSame(1, Tenant::whereKey('prov-resume')->count());
        $this->assertSame(1, Domain::where('tenant_id', 'prov-resume')->count());
        $this->assertSame(1, ProvisioningRun::where('tenant_id', 'prov-resume')->count());
        $this->assertSame(1, $result->tenant->run(fn () => User::count()));

        // Resuming a completed run is refused.
        $this->expectException(ProvisioningException::class);
        app(TenantProvisioner::class)->resume('prov-resume');
    }

    public function test_tenant_create_command_reports_and_prints_password_once(): void
    {
        $this->artisan('tenant:create', [
            'slug' => 'prov-cli',
            'name' => 'Prov CLI',
            '--admin-email' => 'owner@prov-cli.test',
            '--profile' => 'retail_store',
        ])
            ->expectsOutputToContain('pos_test_t_prov_cli')
            ->expectsOutputToContain('Password sementara admin')
            ->assertSuccessful();

        $tenant = Tenant::find('prov-cli');
        $this->assertSame('retail_store', $tenant->business_profile);

        // ADR-0003: the authoritative assignment lives in the tenant DB, and every tenant gets a subscription.
        $this->assertSame('retail_store', $tenant->run(fn () => TenantProfile::current()?->default_business_profile));
        $this->assertSame(['retail_store'], $tenant->run(fn () => TenantProfile::current()?->enabled_business_profiles));
        $this->assertSame('starter', $tenant->subscriptions()->sole()->plan->code);
        $this->assertArrayNotHasKey('business_profile', json_decode((string) DB::connection('central')->table('tenants')->where('id', 'prov-cli')->value('data'), true) ?? []);

        $this->artisan('tenant:create', ['slug' => 'www', 'name' => 'X'])->assertFailed();
    }

    private function request(string $slug, ?string $plan = null): ProvisioningRequest
    {
        return new ProvisioningRequest(
            slug: $slug,
            name: 'Bisnis '.$slug,
            adminEmail: 'owner@example.test',
            plan: $plan,
        );
    }
}
