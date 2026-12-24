<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\Destination;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

class PublicLandingTest extends TestCase
{
    use RefreshDatabase;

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
            ->assertSee('Workspace')
            ->assertSee(route('traveler.trips.create'), false)
            ->assertSee('Start planning')
            ->assertSee(route('geographic.explore'), false);
    }

    public function test_authenticated_admin_can_open_the_landing_page(): void
    {
        $admin = User::factory()->make(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('landing'))
            ->assertOk()
            ->assertSee(route('admin.dashboard'), false)
            ->assertSee('Open admin dashboard')
            ->assertSee('Destinations')
            ->assertSee(route('geographic.explore'), false);
    }

    public function test_privacy_page_renders_from_the_public_navigation(): void
    {
        $this->get(route('privacy'))
            ->assertOk()
            ->assertSee('Clear expectations for your trip plan.');
    }

    public function test_landing_page_uses_catalog_photos_without_credits(): void
    {
        ItineraryFixture::catalog();
        $place = Attraction::where('is_active', true)->firstOrFail();
        $place->forceFill(['slug' => 'nyatapola-temple', 'commons_image_url' => 'https://commons.wikimedia.org/wiki/Special:FilePath/Nyatapol.JPG'])->save();

        $this->get(route('landing'))->assertOk()
            ->assertSee('https://commons.wikimedia.org/wiki/Special:FilePath/Nyatapol.JPG?width=960', false)
            ->assertSee(route('geographic.places.show', $place), false)
            ->assertDontSee('Photo:');
    }

    public function test_trip_started_on_the_landing_page_survives_login(): void
    {
        ItineraryFixture::catalog();
        $user = User::factory()->create();
        $destination = Destination::where('is_active', true)->firstOrFail();
        $start = today()->addDays(10)->toDateString();
        $url = route('traveler.trips.create', ['destination_id' => $destination->id, 'end_date' => $start, 'start_date' => $start, 'traveler_count' => 3]);

        $this->get($url)->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect($url);
        $this->get($url)->assertOk()
            ->assertSee('value="'.$destination->id.'"', false)
            ->assertSee('name="start_date" type="date" value="'.$start.'"', false)
            ->assertSee('max="100" value="3"', false);
    }

    public function test_trip_started_on_the_landing_page_survives_registration(): void
    {
        $url = route('traveler.trips.create', ['traveler_count' => 4]);

        $this->get($url)->assertRedirect(route('login'));
        $this->post(route('register'), ['name' => 'New Traveler', 'nationality' => 'nepali', 'email' => 'new@example.com', 'password' => 'password',
            'password_confirmation' => 'password'])->assertRedirect($url);
    }

    public function test_login_ignores_a_remembered_page_outside_the_traveler_area(): void
    {
        $user = User::factory()->create();

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('traveler.dashboard'));
    }

    public function test_invalid_trip_values_in_the_link_are_ignored(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('traveler.trips.create', ['destination_id' => ['x'], 'start_date' => 'soon', 'end_date' => '2001-01-01', 'traveler_count' => 5000]))
            ->assertOk()->assertDontSee('2001-01-01')->assertDontSee('value="5000"', false);
    }
}
