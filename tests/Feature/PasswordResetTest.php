<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_reset_forms_render(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Reset your password')
            ->assertSee('Send reset instructions');

        $this->get(route('password.reset', [
            'token' => 'example-token',
            'email' => 'asha@example.test',
        ]))
            ->assertOk()
            ->assertSee('Choose a new password')
            ->assertSee('Confirm new password');
    }

    public function test_reset_link_requests_use_generic_feedback_and_send_to_known_accounts(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'asha@example.test']);

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class);

        $this->post(route('password.email'), ['email' => 'unknown@example.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status');

        Notification::assertCount(1);
    }

    public function test_a_valid_reset_token_changes_the_password_hash(): void
    {
        $user = User::factory()->create([
            'email' => 'asha@example.test',
            'password' => 'OldSafe#2026',
        ]);
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewSafe#2026',
            'password_confirmation' => 'NewSafe#2026',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewSafe#2026', $user->fresh()->password));
    }
}
