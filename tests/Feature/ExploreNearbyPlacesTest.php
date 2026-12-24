<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Place;
use App\Models\PlaceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExploreNearbyPlacesTest extends TestCase
{
    use RefreshDatabase;

    public function test_destination_without_attractions_lists_nearby_places_nearest_first(): void
    {
        $destination = Destination::create(['name' => 'Hill Village', 'slug' => 'hill-village', 'destination_type' => 'village',
            'country_code' => 'NP', 'latitude' => 28.3768, 'longitude' => 83.8077, 'status' => 'active', 'is_active' => true]);
        $category = PlaceCategory::firstOrCreate(['slug' => 'museums'], ['name' => 'Museums']);
        foreach ([['Far Museum', 28.42], ['Close Museum', 28.377], ['OSM node 5', 28.377], ['Distant Museum', 28.9]] as $i => [$name, $lat]) {
            Place::create(['osm_type' => 'node', 'osm_id' => $i + 1, 'name' => $name, 'place_category_id' => $category->id,
                'latitude' => $lat, 'longitude' => 83.8077, 'country_code' => 'NP', 'coordinate_source' => 'node', 'geometry_rank' => 1, 'imported_at' => now(), 'last_synced_at' => now(), 'osm_tags' => [], 'geometry' => ['type' => 'Point', 'coordinates' => [83.8077, $lat]]]);
        }

        $this->get(route('geographic.explore', ['catalog' => 'attractions', 'destination_id' => $destination->id]))->assertOk()
            ->assertSee('No attractions listed for Hill Village yet. Showing nearby places.')
            ->assertSeeInOrder(['Close Museum', 'Far Museum'])->assertDontSee('Distant Museum')->assertDontSee('OSM node 5')
            ->assertSee('Museums in Hill Village.')->assertSee('Museums about 4.8 km north of Hill Village.');

        $this->getJson(route('api.osm.places.search', ['destination_id' => $destination->id]))->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.name', 'Close Museum');
    }

    public function test_traveller_can_select_a_map_place_into_saved_places_and_a_trip(): void
    {
        $destination = Destination::create(['name' => 'Hill Village', 'slug' => 'hill-village', 'destination_type' => 'village',
            'country_code' => 'NP', 'latitude' => 28.3768, 'longitude' => 83.8077, 'status' => 'active', 'is_active' => true]);
        $places = [];
        foreach (['museums' => 'Village Museum', 'restaurants' => 'Village Kitchen'] as $slug => $name) {
            $category = PlaceCategory::firstOrCreate(['slug' => $slug], ['name' => $slug]);
            $places[] = Place::create(['osm_type' => 'node', 'osm_id' => count($places) + 1, 'name' => $name, 'place_category_id' => $category->id,
                'latitude' => 28.377, 'longitude' => 83.8077, 'country_code' => 'NP', 'coordinate_source' => 'node', 'geometry_rank' => 1,
                'imported_at' => now(), 'last_synced_at' => now(), 'osm_tags' => [], 'geometry' => ['type' => 'Point', 'coordinates' => [83.8077, 28.377]]]);
        }
        [$museum, $kitchen] = $places;

        $this->postJson(route('traveler.map-places.select', $museum->id), ['save' => true])->assertUnauthorized();
        $traveler = User::factory()->create();
        $this->actingAs($traveler)->postJson(route('traveler.map-places.select', $kitchen->id), ['save' => true])->assertUnprocessable();

        $id = $this->postJson(route('traveler.map-places.select', $museum->id), ['destination_id' => $destination->id, 'save' => true])
            ->assertOk()->assertJsonPath('data.record_type', 'attraction')->json('data.id');
        $this->postJson(route('traveler.map-places.select', $museum->id), ['save' => true])->assertOk()->assertJsonPath('data.id', $id);

        $this->assertDatabaseCount('attractions', 1);
        $this->assertDatabaseHas('attractions', ['id' => $id, 'destination_id' => $destination->id, 'readiness_status' => 'needs_review',
            'verification_status' => 'needs_review', 'data_source' => 'traveller_selection']);
        $this->assertDatabaseHas('saved_places', ['user_id' => $traveler->id, 'attraction_id' => $id]);
        $this->assertDatabaseCount('admin_activity_logs', 0);
        // One traveller's pick must not replace the nearby list for everyone.
        $this->get(route('geographic.explore', ['catalog' => 'attractions', 'destination_id' => $destination->id]))
            ->assertOk()->assertSee('Showing nearby places.')->assertSee('Village Kitchen');
    }
}
