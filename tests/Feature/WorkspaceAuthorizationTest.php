<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_authenticated_users_can_open_workspace_dashboards(): void
    {
        $this->get(route('traveler.dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_travelers_cannot_open_admin_dashboard(): void
    {
        $traveler = User::factory()->create();

        $this->actingAs($traveler)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_admins_can_open_admin_dashboard_but_not_traveler_dashboard(): void
    {
        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Registered accounts');

        $this->actingAs($admin)
            ->get(route('traveler.dashboard'))
            ->assertForbidden();
    }

    public function test_admin_role_can_only_be_granted_to_an_existing_active_user_through_artisan(): void
    {
        $user = User::factory()->create(['email' => 'admin@example.test']);

        $this->artisan('app:promote-admin', ['email' => $user->email])
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', [
            'email' => $user->email,
            'role' => 'admin',
        ]);

        $inactiveUser = User::factory()->create(['email' => 'inactive-admin@example.test']);
        $inactiveUser->is_active = false;
        $inactiveUser->save();

        $this->artisan('app:promote-admin', ['email' => $inactiveUser->email])
            ->assertExitCode(1);

        $this->assertDatabaseHas('users', [
            'email' => $inactiveUser->email,
            'role' => 'traveler',
        ]);
    }

    public function test_inactive_accounts_cannot_use_an_existing_session_to_open_workspaces(): void
    {
        $user = User::factory()->create();
        $user->is_active = false;
        $user->save();

        $this->actingAs($user)
            ->get(route('traveler.dashboard'))
            ->assertForbidden();
    }

    public function test_traveler_dashboard_uses_only_the_signed_in_users_trips(): void
    {
        $traveler = User::factory()->create();
        $otherTraveler = User::factory()->create();

        $traveler->trips()->create([
            'title' => 'My Kathmandu plan',
            'trip_type' => 'city',
            'start_date' => today()->addDays(30),
            'end_date' => today()->addDays(32),
            'status' => 'planned',
        ]);

        $otherTraveler->trips()->create([
            'title' => 'Private Pokhara plan',
            'trip_type' => 'city',
            'start_date' => today()->addDays(30),
            'end_date' => today()->addDays(32),
            'status' => 'planned',
        ]);

        $this->actingAs($traveler)
            ->get(route('traveler.dashboard'))
            ->assertOk()
            ->assertSee('My Kathmandu plan')
            ->assertDontSee('Private Pokhara plan');
    }
}
