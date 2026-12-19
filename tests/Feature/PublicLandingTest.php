<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class PublicLandingTest extends TestCase
{
    public function test_landing_page_contains_the_required_public_sections(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('Plan a trip')
            ->assertSee('Kathmandu Valley')
            ->assertSee('Pokhara')
            ->assertSee('How it works')
            ->assertSee('Illustrative example')
            ->assertSee('Route planning preview')
            ->assertSee('Does Smart Trip Planner book travel or accommodation?')
            ->assertSee('You arrange and pay for transport, accommodation, tickets, permits, and other services independently.');
    }

    public function test_guest_navigation_links_to_authentication_pages(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee(route('login'), false)
            ->assertSee(route('register'), false);
    }

    public function test_authenticated_traveler_can_open_the_landing_page(): void
    {
        $traveler = User::factory()->make();

        $this->actingAs($traveler)
            ->get(route('landing'))
            ->assertOk()
            ->assertSee(route('traveler.dashboard'), false)
            ->assertSee('Open your workspace')
            ->assertSee('Explore destinations')
            ->assertSee(route('landing').'#destinations', false);
    }

    public function test_authenticated_admin_can_open_the_landing_page(): void
    {
        $admin = User::factory()->make(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('landing'))
            ->assertOk()
            ->assertSee(route('admin.dashboard'), false)
            ->assertSee('Open your workspace')
            ->assertSee('Explore destinations')
            ->assertSee(route('landing').'#destinations', false);
    }

    public function test_privacy_page_renders_from_the_public_navigation(): void
    {
        $this->get(route('privacy'))
            ->assertOk()
            ->assertSee('Clear expectations for your trip plan.');
    }
}
