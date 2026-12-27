<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Provisioning\ProvisioningRequest;
use App\Domain\Platform\Provisioning\TenantProvisioner;
use App\Models\User;
use Tests\TestCase;

/** P6-18: the demo accounts of `tenant:create --sample` can use the dashboard right away. */
class SampleDemoAccountsTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false; // provisioning creates real databases

    public static function profiles(): array
    {
        return ['F&B' => ['demo-fnb', 'fnb'], 'retail' => ['demo-retail', 'retail_store']];
    }

    /** @dataProvider profiles */
    public function test_demo_accounts_open_the_dashboard_without_email_verification(string $slug, string $profile): void
    {
        app(TenantProvisioner::class)->provision(new ProvisioningRequest(
            slug: $slug,
            name: 'Demo '.$slug,
            adminEmail: 'owner@example.test',
            businessProfile: $profile,
            withSampleData: true,
        ));

        $this->actingInTenant($slug);

        foreach (['arya@gmail.com', 'cashier@gmail.com'] as $email) {
            $user = User::where('email', $email)->firstOrFail();

            $this->actingAs($user)->get('/dashboard/access')->assertOk();
            $this->actingAs($user)->get('/dashboard')->assertOk();
        }
    }
}
