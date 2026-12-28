<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

/**
 * P6-14 (#121): each group of public endpoints has its own rate limit counter, per tenant and IP.
 * Polling a queue display must not use up forgot-password, and one tenant must not lock out another.
 * Switches tenants mid-test, so no wrapping transaction; the requests write no tenant data.
 */
class TenantRateLimitTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createBareTenant('rate-a');
        $this->createBareTenant('rate-b');
    }

    public function test_queue_display_polling_does_not_use_up_forgot_password(): void
    {
        $this->actingInTenant('rate-a');

        for ($i = 0; $i < 6; $i++) {
            $this->getJson('/api/queue-display/'.str_repeat('x', 40))->assertNotFound();
        }

        $this->forgotPassword()->assertStatus(302);
    }

    public function test_one_tenant_does_not_lock_out_another(): void
    {
        $this->actingInTenant('rate-a');
        for ($i = 0; $i < 5; $i++) {
            $this->forgotPassword()->assertStatus(302);
        }
        $this->forgotPassword()->assertStatus(429);

        $this->actingInTenant('rate-b');
        $this->forgotPassword()->assertStatus(302);
    }

    public function test_each_group_still_enforces_its_own_limit(): void
    {
        config(['security.fnb.qr_rate_limit' => '3,1']);
        $this->actingInTenant('rate-a');

        for ($i = 0; $i < 3; $i++) {
            $this->getJson('/api/queue-display/'.str_repeat('y', 40))->assertNotFound();
        }
        $this->getJson('/api/queue-display/'.str_repeat('y', 40))->assertStatus(429);

        // The QR menu group has its own counter.
        $this->getJson('/api/qr/'.fake()->uuid())->assertNotFound();
    }

    private function forgotPassword()
    {
        return $this->from('/forgot-password')->post('/forgot-password', ['email' => 'tidak-ada@contoh.test'] + $this->botGuardPayload());
    }
}
