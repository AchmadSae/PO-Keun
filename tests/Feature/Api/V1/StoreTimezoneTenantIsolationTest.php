<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Tests\TestCase;

/** P7-06.10 (#189): each store gets its own timezone in /me. */
class StoreTimezoneTenantIsolationTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    public function test_me_has_the_timezone_of_its_own_tenant(): void
    {
        $zones = ['zona-api-a' => 'Asia/Makassar', 'zona-api-b' => 'Asia/Jayapura'];
        foreach ($zones as $slug => $timezone) {
            $this->createBareTenant($slug)->update(['timezone' => $timezone]);
        }

        foreach ($zones as $slug => $timezone) {
            $this->actingInTenant($slug);
            $this->actingAs(User::factory()->create())->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.store.timezone', $timezone);
        }
    }
}
