<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Audit\Models\AuditLog;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** P7-06.2 (#145): signing in and out of /api/v1, passwords, and the error codes of ADR-0008 around them. */
class AuthApiTest extends TestCase
{
    public function test_login_me_and_logout_work_over_json(): void
    {
        $user = User::factory()->create(['password' => 'rahasia-kasir']);

        $this->get('/api/v1/auth/form')->assertOk()
            ->assertCookie('XSRF-TOKEN')
            ->assertJsonStructure(['data' => ['bot_guard' => ['token_field', 'token', 'honeypot_field']]]);

        $this->login($user->email, 'rahasia-kasir')->assertOk()
            ->assertJsonPath('data.user.email', $user->email)
            ->assertJsonPath('data.must_change_password', false);
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, AuditLog::where('event', 'auth.login_succeeded')->count());

        $this->get('/api/v1/me')->assertOk()->assertJsonPath('data.user.id', $user->id);

        $this->post('/api/v1/auth/logout')->assertNoContent();
        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('event', 'auth.logout')->count());
    }

    public function test_a_guest_gets_401_and_never_a_redirect(): void
    {
        // Without an Accept header, the way a browser navigation would ask.
        foreach ([['get', 'me'], ['get', 'profile'], ['get', 'notifications'], ['post', 'outlets/switch'], ['post', 'auth/logout']] as [$method, $path]) {
            $this->{$method}("/api/v1/{$path}")->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
        }
    }

    public function test_wrong_password_is_422_and_repeating_it_is_429(): void
    {
        $user = User::factory()->create();

        $this->login($user->email, 'salah')->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['message', 'errors' => ['email']]);

        foreach (range(2, 5) as $attempt) {
            $this->login($user->email, 'salah')->assertStatus(422);
        }

        $this->login($user->email, 'salah')->assertStatus(429)
            ->assertJsonPath('code', 'too_many_requests')
            ->assertHeader('Retry-After');
        $this->assertGuest();
    }

    public function test_login_without_the_bot_guard_token_is_refused(): void
    {
        $this->post('/api/v1/auth/login', ['email' => 'a@b.test', 'password' => 'x'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['human']]);
    }

    public function test_a_write_without_the_csrf_token_is_419(): void
    {
        // Laravel skips the CSRF check under PHPUnit; switch it back on for this test.
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $this->post('/api/v1/auth/login', ['email' => 'a@b.test', 'password' => 'x'])
            ->assertStatus(419)->assertJsonPath('code', 'csrf_token_mismatch');

        $this->withSession(['_token' => 'token-benar'])
            ->post('/api/v1/auth/login', ['email' => 'a@b.test', 'password' => 'x'], ['X-CSRF-TOKEN' => 'token-benar'])
            ->assertStatus(422);
    }

    public function test_a_one_time_password_must_be_replaced_before_anything_else(): void
    {
        $user = User::factory()->create(['password' => 'sekali-pakai', 'must_change_password' => true]);
        $this->actingAs($user);

        $this->get('/api/v1/me')->assertOk()->assertJsonPath('data.user.must_change_password', true);

        foreach (['profile', 'notifications', 'regions/provinces'] as $path) {
            $this->get("/api/v1/{$path}")->assertStatus(403)->assertJsonPath('code', 'password_change_required');
        }

        $this->put('/api/v1/auth/password', ['current_password' => 'salah', 'password' => 'Password-baru-1', 'password_confirmation' => 'Password-baru-1'])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['current_password']]);
        $this->put('/api/v1/auth/password', ['current_password' => 'sekali-pakai', 'password' => 'Password-baru-1', 'password_confirmation' => 'Password-baru-1'])
            ->assertNoContent();

        $this->assertTrue(Hash::check('Password-baru-1', $user->fresh()->password));
        $this->get('/api/v1/profile')->assertOk();
    }

    public function test_an_expired_session_is_401(): void
    {
        $this->actingAs(User::factory()->create())
            ->withSession(['security.session_started_at' => now()->subDay()->timestamp])
            ->get('/api/v1/me')
            ->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
        $this->assertGuest();
    }

    public function test_a_session_of_one_tenant_is_refused_on_another_tenants_host(): void
    {
        $user = User::factory()->create();

        $this->login($user->email, 'password')->assertOk();
        // The next request must take the user from the session, as a new PHP process would.
        auth()->forgetGuards();
        $this->get('/api/v1/me')->assertOk();

        auth()->forgetGuards();
        $this->withSession(['_tenant' => 'test-b'])
            ->get('/api/v1/me')->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
        $this->assertGuest();
    }

    public function test_forgot_password_answers_the_same_for_unknown_addresses_and_reset_works(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        foreach ([$user->email, 'tidak-ada@example.test'] as $email) {
            $this->post('/api/v1/auth/forgot-password', ['email' => $email, ...$this->botGuardPayload()])->assertNoContent();
        }
        Notification::assertSentTo($user, ResetPassword::class);

        $payload = ['email' => $user->email, 'password' => 'Password-baru-1', 'password_confirmation' => 'Password-baru-1'];
        $this->post('/api/v1/auth/reset-password', [...$payload, 'token' => 'salah'])->assertStatus(422);
        $this->post('/api/v1/auth/reset-password', [...$payload, 'token' => Password::createToken($user)])->assertNoContent();
        $this->assertTrue(Hash::check('Password-baru-1', $user->fresh()->password));
    }

    public function test_confirm_password_opens_the_step_up_window(): void
    {
        $this->actingAs(User::factory()->create(['password' => 'rahasia-kasir']));

        $this->post('/api/v1/auth/confirm-password', ['password' => 'salah'])->assertStatus(422);
        $this->post('/api/v1/auth/confirm-password', ['password' => 'rahasia-kasir'])->assertNoContent();

        $this->assertNotNull($this->get('/api/v1/me')->json('data.password_confirmed_until'));
    }

    public function test_an_inactive_tenant_is_503_with_its_own_code(): void
    {
        tenant()->update(['status' => Tenant::STATUS_SUSPENDED]);

        $this->get('/api/v1/auth/form')->assertStatus(503)->assertJsonPath('code', 'tenant_inactive');
    }

    private function login(string $email, string $password): TestResponse
    {
        return $this->post('/api/v1/auth/login', ['email' => $email, 'password' => $password, ...$this->botGuardPayload()]);
    }
}
