<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_traveler_can_view_profile_and_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('traveler.profile'))
            ->assertOk()
            ->assertSee('Profile and preferences')
            ->assertSee('Default travel preferences')
            ->assertSee('Save profile and preferences');
    }

    public function test_a_traveler_can_update_profile_and_default_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('traveler.profile.update'), [
                'name' => 'Asha Shrestha',
                'email' => 'asha.shrestha@example.test',
                'current_password' => 'password',
                'phone' => '+977 9800000000',
                'preferred_currency' => 'npr',
                'default_travel_pace' => 'relaxed',
                'indoor_outdoor_preference' => 'outdoor',
            ])
            ->assertRedirect(route('traveler.profile'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Asha Shrestha',
            'email' => 'asha.shrestha@example.test',
            'phone' => '+977 9800000000',
            'preferred_currency' => 'NPR',
        ]);
        $this->assertDatabaseHas('user_preferences', [
            'user_id' => $user->id,
            'default_travel_pace' => 'relaxed',
            'default_currency' => 'NPR',
            'indoor_outdoor_preference' => 'outdoor',
        ]);
    }

    public function test_profile_validation_preserves_existing_account_data(): void
    {
        $user = User::factory()->create();
        User::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($user)
            ->put(route('traveler.profile.update'), [
                'name' => 'Attempted Change',
                'email' => 'taken@example.test',
                'preferred_currency' => 'US',
                'default_travel_pace' => 'unlimited',
                'indoor_outdoor_preference' => 'unknown',
            ])
            ->assertSessionHasErrors([
                'email',
                'preferred_currency',
                'default_travel_pace',
                'indoor_outdoor_preference',
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ]);
    }
}
