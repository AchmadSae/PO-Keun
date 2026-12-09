<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Tests\TestCase;

/** PRD §12.2 step 6: a provisioned admin must replace the one-time password first. */
class MustChangePasswordTest extends TestCase
{
    public function test_user_with_one_time_password_is_sent_to_profile(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('profile.edit'));
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
    }

    public function test_changing_password_clears_the_flag(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);

        $this->actingAs($user)
            ->withSession($this->recentlyConfirmedSession())
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'New-Strong-Pass-123!',
                'password_confirmation' => 'New-Strong-Pass-123!',
            ])
            ->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()->must_change_password);
    }
}
