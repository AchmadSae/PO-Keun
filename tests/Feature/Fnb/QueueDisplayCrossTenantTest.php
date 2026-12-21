<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Fnb\Models\FnbQueueDisplay;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P4-04 (#37): a queue-display token is only ever looked up in its own tenant's database,
 * so a token minted in one tenant can never resolve in another. Switches tenants mid-test,
 * so no wrapping transaction (same reasoning as CrossTenantIsolationTest) — and dedicated
 * tenants of its own, not the shared test-a/test-b, since writes here are never rolled back
 * and would otherwise permanently pollute the default tenants every other test runs in.
 */
class QueueDisplayCrossTenantTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    public function test_a_tenants_display_token_does_not_resolve_in_another_tenant(): void
    {
        $this->createBareTenant('queue-display-a');
        $this->createBareTenant('queue-display-b');

        $this->actingInTenant('queue-display-a');
        $display = FnbQueueDisplay::create(['outlet_id' => Outlet::default()->id, 'token' => Str::random(40)]);

        $this->actingInTenant('queue-display-b');
        $this->getJson("/api/queue-display/{$display->token}")->assertNotFound();
    }
}
