<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_traveler_can_register_with_a_hashed_password(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Asha Traveler',
            'nationality' => 'nepali',
            'email' => 'asha@example.test',
            'password' => 'TravelSafe#2026',
            'password_confirmation' => 'TravelSafe#2026',
            'role' => 'admin',
        ]);

        $response->assertRedirect(route('traveler.dashboard'));
        $this->assertAuthenticated();

        $user = User::where('email', 'asha@example.test')->firstOrFail();
        $this->assertSame('traveler', $user->role);
        $this->assertTrue(Hash::check('TravelSafe#2026', $user->password));
    }

    public function test_registration_validates_duplicate_email_password_confirmation(): void
    {
        User::factory()->create(['email' => 'existing@example.test']);

        $this->from(route('register'))
            ->post(route('register.store'), [
                'name' => 'Asha Traveler',
                'nationality' => 'nepali',
                'email' => 'existing@example.test',
                'password' => 'short',
                'password_confirmation' => 'different',
            ])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_a_registered_traveler_can_log_in_and_log_out(): void
    {
        $user = User::factory()->create([
            'email' => 'asha@example.test',
            'password' => 'TravelSafe#2026',
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'TravelSafe#2026',
            'remember' => '1',
        ])->assertRedirect(route('traveler.dashboard'));

        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))
            ->assertRedirect(route('landing'));

        $this->assertGuest();
    }

    public function test_an_admin_is_redirected_to_the_protected_admin_workspace_after_login(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.test',
            'password' => 'TravelSafe#2026',
        ]);
        $admin->role = 'admin';
        $admin->save();

        $this->post(route('login.store'), [
            'email' => $admin->email,
            'password' => 'TravelSafe#2026',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_invalid_credentials_and_inactive_accounts_are_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'inactive@example.test',
            'password' => 'TravelSafe#2026',
        ]);
        $user->is_active = false;
        $user->save();

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'TravelSafe#2026',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
