<?php

namespace Tests\Feature\Platform;

use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\TestCase;

/** TEN-005: platform operators and tenant users never share an authentication boundary. */
class PlatformAuthBoundaryTest extends TestCase
{
    protected ?string $tenant = null;

    public function test_platform_user_can_sign_in_on_central_domain(): void
    {
        PlatformUser::create(['name' => 'Ops', 'email' => 'ops@pokeun.test', 'password' => 'secret-pass', 'role' => 'owner']);

        $this->post('http://localhost/platform/login', ['email' => 'ops@pokeun.test', 'password' => 'secret-pass'])
            ->assertRedirect('http://localhost/platform');

        $this->assertAuthenticated('platform');
        $this->get('http://localhost/platform')->assertOk();
    }

    public function test_suspended_platform_user_cannot_sign_in(): void
    {
        PlatformUser::create(['name' => 'Old', 'email' => 'old@pokeun.test', 'password' => 'secret-pass', 'status' => 'disabled']);

        $this->post('http://localhost/platform/login', ['email' => 'old@pokeun.test', 'password' => 'secret-pass'])
            ->assertSessionHasErrors('email');

        $this->assertGuest('platform');
    }

    public function test_tenant_user_credentials_do_not_work_on_platform(): void
    {
        $email = 'tenant-'.Str::lower(Str::random(6)).'@example.test';
        Tenant::find('test-a')->run(fn () => User::create(['name' => 'T', 'email' => $email, 'password' => 'secret-pass']));

        $this->post('http://localhost/platform/login', ['email' => $email, 'password' => 'secret-pass'])
            ->assertSessionHasErrors('email');

        $this->assertGuest('platform');
    }

    public function test_platform_credentials_do_not_work_on_tenant_login(): void
    {
        PlatformUser::create(['name' => 'Ops', 'email' => 'ops2@pokeun.test', 'password' => 'secret-pass']);

        $this->post('http://'.static::domainFor('test-a').'/login', [
            'email' => 'ops2@pokeun.test',
            'password' => 'secret-pass',
        ] + $this->botGuardPayload())->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }
}
