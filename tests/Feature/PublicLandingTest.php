<?php

namespace Tests\Feature;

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
            ->assertSee('Does Smart Itinerary Planner book travel or accommodation?')
            ->assertSee('You arrange and pay for transport, accommodation, tickets, permits, and other services independently.');
    }

    public function test_guest_navigation_links_to_authentication_pages(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee(route('login'), false)
            ->assertSee(route('register'), false);
    }
}
