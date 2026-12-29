<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use App\Support\FestivalCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FestivalCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function trip(User $owner, string $start, string $end): Trip
    {
        return Trip::create(['user_id' => $owner->id, 'title' => 'Autumn visit', 'start_date' => $start, 'end_date' => $end, 'budget_currency' => 'NPR']);
    }

    public function test_a_trip_is_warned_about_festivals_on_its_dates_only(): void
    {
        $user = User::factory()->create();
        $dashain = $this->trip($user, '2027-10-08', '2027-10-12');
        $quiet = $this->trip($user, '2027-07-01', '2027-07-05');

        $this->actingAs($user)->get(route('traveler.trips.show', $dashain))->assertOk()
            ->assertSee('Festivals and holidays during your trip')->assertSee('Dashain')->assertDontSee('Tihar');
        $this->get(route('traveler.trips.show', $quiet))->assertOk()->assertDontSee('Festivals and holidays during your trip');
    }

    public function test_local_festivals_need_a_matching_destination(): void
    {
        $trip = $this->trip(User::factory()->create(), '2027-09-14', '2027-09-16');

        $this->assertNotContains('Indra Jatra', FestivalCalendar::forTrip($trip)->pluck('name'));
    }

    public function test_every_entry_is_in_order_and_inside_the_covered_period(): void
    {
        foreach (FestivalCalendar::events() as $event) {
            $this->assertTrue($event['from']->lte($event['to']), $event['name']);
            $this->assertTrue($event['to']->lte(FestivalCalendar::coveredUntil()), $event['name']);
            $this->assertContains($event['level'], ['closures', 'crowds']);
        }
    }

    public function test_the_calendar_page_is_public(): void
    {
        $this->travelTo('2027-01-01');

        $this->get(route('festivals'))->assertOk()->assertSee('October 2027')->assertSee('Tihar');
    }
}
