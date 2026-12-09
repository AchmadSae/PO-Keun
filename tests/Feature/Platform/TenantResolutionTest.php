<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Models\Domain;
use App\Domain\Platform\Models\Tenant;
use Tests\TestCase;

/** TEN-004: the tenant comes only from a registered host; central and tenant routes never mix. */
class TenantResolutionTest extends TestCase
{
    protected ?string $tenant = null; // central context, central transaction only

    public function test_unknown_host_gets_404_everywhere(): void
    {
        foreach (['/', '/login', '/dashboard', '/api/qr/'.fake()->uuid(), '/platform/login'] as $path) {
            $this->get('http://nobody.localhost'.$path)->assertNotFound();
        }

        $this->postJson('http://nobody.localhost/api/webhooks/midtrans', [])->assertNotFound();
    }

    public function test_central_domain_cannot_reach_tenant_routes(): void
    {
        $this->get('http://localhost/login')->assertNotFound();
        $this->get('http://localhost/dashboard')->assertNotFound();
        $this->getJson('http://localhost/api/qr/'.fake()->uuid())->assertNotFound();
        $this->postJson('http://localhost/api/webhooks/midtrans', [])->assertNotFound();
    }

    public function test_tenant_domain_cannot_reach_platform_routes(): void
    {
        $this->get('http://'.static::domainFor('test-a').'/platform/login')->assertNotFound();
        $this->get('http://'.static::domainFor('test-a').'/platform')->assertNotFound();
    }

    public function test_tenant_domain_serves_tenant_login_and_central_serves_platform(): void
    {
        $this->get('http://'.static::domainFor('test-a').'/login')->assertOk();
        $this->get('http://localhost/platform/login')->assertOk();
        $this->get('http://localhost/platform')->assertRedirect('http://localhost/platform/login');
        $this->get('http://'.static::domainFor('test-a').'/dashboard')->assertRedirect('http://'.static::domainFor('test-a').'/login');
    }

    public function test_tenant_cannot_be_chosen_by_request_input(): void
    {
        $this->get('http://localhost/login?tenant=test-a')->assertNotFound();
        $this->get('http://nobody.localhost/login', ['X-Tenant' => 'test-a'])->assertNotFound();
    }

    public function test_inactive_tenant_is_blocked(): void
    {
        Tenant::create(['id' => 'suspended-co', 'name' => 'Suspended Co', 'status' => Tenant::STATUS_SUSPENDED]);
        Domain::create(['domain' => 'suspended-co.localhost', 'tenant_id' => 'suspended-co', 'is_primary' => true]);

        $this->get('http://suspended-co.localhost/login')->assertStatus(503);
    }
}
