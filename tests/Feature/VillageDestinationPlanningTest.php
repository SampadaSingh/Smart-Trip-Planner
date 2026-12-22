<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Trip;
use App\Services\Planning\ItineraryInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ItineraryFixture;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

class VillageDestinationPlanningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2));
    }

    private function village(Destination $town, string $name = 'Chandragiri', float $lat = 27.715, float $lng = 85.315): Destination
    {
        return Destination::forceCreate(['name' => $name, 'slug' => strtolower($name).'-village', 'destination_type' => 'village',
            'parent_id' => $town->id, 'country_code' => 'NP', 'is_active' => true, 'latitude' => $lat, 'longitude' => $lng]);
    }

    private function trip(array $catalog, Destination $destination): Trip
    {
        $this->post(route('traveler.trips.store'), ItineraryFixture::draft($catalog, ['destination_ids' => [$destination->id]]))
            ->assertRedirect()->assertSessionHasNoErrors();

        return Trip::latest('id')->firstOrFail();
    }

    public function test_village_trip_uses_attractions_catalogued_under_nearby_towns(): void
    {
        $catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        $village = $this->village($catalog['destination']);

        $input = app(ItineraryInput::class)->capture($this->trip($catalog, $village));

        $this->assertNotEmpty($input['attractions']);
        foreach ($input['attractions'] as $place) {
            $this->assertSame('region-'.$village->id, $place['destination']);
            $this->assertSame([], $place['issues']);
        }
    }

    public function test_village_far_from_every_attraction_gets_no_borrowed_stops(): void
    {
        $catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        $far = $this->village($catalog['destination'], 'Far Hamlet', 28.6, 83.6);

        $input = app(ItineraryInput::class)->capture($this->trip($catalog, $far));

        $this->assertSame([], $input['attractions']);
        $this->get(route('traveler.trips.show', Trip::latest('id')->first()))
            ->assertSee('We have no places to visit listed for Far Hamlet yet')->assertDontSee('Generate itinerary');
    }

    public function test_town_trip_includes_attractions_catalogued_under_its_villages(): void
    {
        $catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        $village = $this->village($catalog['destination']);
        $catalog['places'][1]->forceFill(['destination_id' => $village->id])->save();

        $input = app(ItineraryInput::class)->capture($this->trip($catalog, $catalog['destination']));

        $moved = collect($input['attractions'])->firstWhere('id', $catalog['places'][1]->id);
        $this->assertNotNull($moved);
        $this->assertSame('region-'.$catalog['destination']->id, $moved['destination']);
    }

    public function test_candidate_pool_is_sized_to_what_the_trip_days_can_hold(): void
    {
        $catalog = ItineraryFixture::catalog();
        foreach (range(1, 12) as $i) {
            PlanningCatalogFixture::attraction('fixture-extra-'.$i)->forceFill(['latitude' => 27.70 + $i / 1000, 'longitude' => 85.30])->save();
        }
        $this->actingAs(ItineraryFixture::traveler());
        // One relaxed day holds three visits; the pool adds 20% plus two alternatives for repairs and budget.
        $this->post(route('traveler.trips.store'), ItineraryFixture::draft($catalog, ['travel_pace' => 'relaxed', 'budget_amount' => '50000.00']))
            ->assertSessionHasNoErrors();

        $input = app(ItineraryInput::class)->capture(Trip::latest('id')->firstOrFail());

        $this->assertCount(6, $input['attractions']);
    }

    public function test_lookup_finds_villages_with_their_nearest_town_and_hides_inactive_from_travelers(): void
    {
        $town = Destination::forceCreate(['name' => 'Kusma', 'slug' => 'kusma', 'destination_type' => 'town',
            'country_code' => 'NP', 'is_active' => true, 'latitude' => 28.22, 'longitude' => 83.68]);
        $this->village($town, 'Ghandruk', 28.37, 83.80);
        Destination::forceCreate(['name' => 'Ghandruk Old', 'slug' => 'ghandruk-old', 'destination_type' => 'village',
            'country_code' => 'NP', 'is_active' => false, 'latitude' => 28.37, 'longitude' => 83.81]);

        $this->getJson(route('api.destinations.lookup', ['q' => 'ghand']))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Ghandruk')
            ->assertJsonPath('data.0.label', 'Ghandruk · Village near Kusma');
        $this->getJson(route('api.destinations.lookup', ['q' => 'ghand', 'include_inactive' => 1]))->assertJsonCount(1, 'data');
        $this->getJson(route('api.destinations.lookup'))->assertOk()->assertJsonPath('data', []);
    }
}
