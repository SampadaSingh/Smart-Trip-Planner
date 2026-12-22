<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Models\User;
use App\Policies\AttractionPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeographicInterfaceTest extends TestCase
{
    use RefreshDatabase;

    private function place(array $attributes = []): Attraction
    {
        $destination = Destination::firstOrCreate(['slug' => 'kathmandu'], ['name' => 'Kathmandu', 'destination_type' => 'city', 'country_code' => 'NP', 'latitude' => 27.7172, 'longitude' => 85.3240, 'is_active' => true]);
        $category = AttractionCategory::firstOrCreate(['slug' => 'museums'], ['name' => 'Museums', 'is_active' => true]);

        return Attraction::create(array_merge(['destination_id' => $destination->id, 'category_id' => $category->id, 'name' => 'Museum', 'slug' => 'museum-'.Attraction::count(), 'place_type' => 'attraction', 'latitude' => 27.7172, 'longitude' => 85.3240, 'is_active' => true], $attributes));
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'admin'])->save();

        return $user;
    }

    public function test_explore_and_place_pages_render_escaped_catalog_data_and_visible_attribution(): void
    {
        $place = $this->place(['name' => '<script>alert(1)</script>', 'website' => 'javascript:alert(1)']);
        $this->get(route('geographic.explore', ['catalog' => 'attractions']))->assertOk()->assertSee('OpenStreetMap contributors')->assertSee($place->name)->assertDontSee($place->name, false)->assertSee('data-map-root', false)
            ->assertSee('data-planner-view="explore"', false)->assertSee('data-planner-view="route"', false)
            ->assertSee('class="planner-map-tab" data-planner-view="map"', false);
        $this->get(route('geographic.places.show', $place))->assertOk()->assertDontSee('not been verified')->assertDontSee('href="javascript:', false)->assertDontSee('Unavailable')->assertDontSee('Quality score');
    }

    public function test_public_search_returns_local_destination_matches_and_hides_inactive_places_and_destinations(): void
    {
        Http::preventStrayRequests();
        $visible = $this->place();
        $this->place(['name' => 'Hidden museum', 'is_active' => false]);
        $inactive = Destination::create(['name' => 'Hidden city', 'slug' => 'hidden', 'destination_type' => 'city', 'is_active' => false]);
        $this->place(['name' => 'Museum in hidden city', 'destination_id' => $inactive->id]);
        $this->getJson(route('api.places.search'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible->id)->assertJsonMissingPath('data.0.osm_snapshot');
        $this->getJson(route('api.places.search', ['q' => 'Kathmandu']))->assertOk()->assertJsonPath('destinations.0.name', 'Kathmandu');
        Http::assertNothingSent();
    }

    public function test_bounds_filter_is_bounded_and_cached_results_are_invalidated_after_admin_edit(): void
    {
        $place = $this->place();
        $this->place(['name' => 'Outside', 'latitude' => 28.7]);
        $bounds = ['south' => 27.7, 'north' => 27.8, 'west' => 85.3, 'east' => 85.4];
        $this->getJson(route('api.places.bounds', $bounds))->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->admin())->put(route('admin.geographic.attractions.update', $place), ['name' => 'Reviewed museum', 'destination_id' => $place->destination_id, 'verification_status' => 'verified', 'is_active' => 0])->assertSessionHasNoErrors()->assertRedirect();
        $this->getJson(route('api.places.bounds', $bounds))->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('attractions', ['id' => $place->id, 'name' => 'Reviewed museum', 'is_active' => false]);
        $this->assertContains('name', $place->fresh()->curated_fields);
        $this->assertDatabaseHas('admin_activity_logs', ['entity_id' => $place->id, 'action' => 'geographic.attraction.updated']);
    }

    public function test_dense_bounds_results_signal_truncation(): void
    {
        config(['geographic.marker_limit' => 1]);
        $this->place();
        $this->place(['name' => 'Second']);
        $this->getJson(route('api.places.bounds', ['south' => 27.7, 'north' => 27.8, 'west' => 85.3, 'east' => 85.4]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('truncated', true);
    }

    public function test_invalid_or_oversized_bounds_and_coordinate_queries_return_422(): void
    {
        $this->getJson(route('api.places.bounds', ['south' => -80, 'north' => 80, 'west' => -170, 'east' => 170]))->assertUnprocessable()->assertJsonValidationErrors('bounds');
        $this->getJson(route('api.places.bounds', ['south' => 30, 'north' => 20, 'west' => 85, 'east' => 86]))->assertUnprocessable()->assertJsonValidationErrors('north');
        $this->getJson(route('api.places.nearby', ['latitude' => 91, 'longitude' => 85, 'radius' => 500]))->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->getJson(route('api.places.nearby', ['latitude' => 27, 'longitude' => 85, 'radius' => 100000]))->assertUnprocessable()->assertJsonValidationErrors('radius');
    }

    public function test_nearby_response_labels_great_circle_distance_and_orders_results(): void
    {
        $near = $this->place();
        $this->place(['name' => 'Farther museum', 'latitude' => 27.725]);
        $this->getJson(route('api.places.nearby', ['latitude' => 27.7172, 'longitude' => 85.324, 'radius' => 2000]))->assertOk()->assertJsonPath('distance_type', 'great_circle')->assertJsonPath('data.0.id', $near->id)->assertJsonPath('data.0.distance_meters', 0);
    }

    public function test_inactive_detail_is_hidden_from_public_and_visible_to_admin(): void
    {
        $place = $this->place(['is_active' => false]);
        $this->getJson(route('api.places.show', $place))->assertNotFound();
        $this->get(route('geographic.places.show', $place))->assertNotFound();
        $this->actingAs($this->admin())->getJson(route('api.places.show', $place))->assertOk();
    }

    public function test_favorites_are_idempotent_and_owned_by_the_current_traveler(): void
    {
        $place = $this->place();
        $other = User::factory()->create();
        $traveler = User::factory()->create();
        $this->actingAs($other)->postJson(route('traveler.saved-places.store', $place))->assertOk();
        $this->actingAs($traveler)->postJson(route('traveler.saved-places.store', $place), ['user_id' => $other->id])->assertOk()->assertJsonPath('saved', true);
        $this->postJson(route('traveler.saved-places.store', $place))->assertOk();
        $this->assertDatabaseCount('saved_places', 2);
        $this->deleteJson(route('traveler.saved-places.destroy', $place))->assertOk();
        $this->assertDatabaseHas('saved_places', ['user_id' => $other->id, 'attraction_id' => $place->id]);
        $this->assertDatabaseMissing('saved_places', ['user_id' => $traveler->id, 'attraction_id' => $place->id]);
    }

    public function test_saved_list_is_private_and_unavailable_records_can_be_removed(): void
    {
        $place = $this->place();
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('traveler.saved-places.store', $place))->assertOk();
        $place->update(['is_active' => false]);
        $this->get(route('traveler.saved-places.index'))->assertOk()->assertSee('Currently unavailable');
        $this->deleteJson(route('traveler.saved-places.destroy', $place))->assertOk();
    }

    public function test_authentication_and_role_boundaries_protect_provider_and_import_operations(): void
    {
        Http::preventStrayRequests();
        $this->getJson(route('api.geocode.search', ['q' => 'Kathmandu']))->assertUnauthorized();
        $this->actingAs(User::factory()->create())->get(route('admin.geographic.index'))->assertForbidden();
        $this->postJson(route('admin.geographic.imports.store'), [])->assertForbidden();
        $inactive = User::factory()->create();
        $inactive->forceFill(['is_active' => false])->save();
        $this->actingAs($inactive)->getJson(route('api.geocode.search', ['q' => 'Kathmandu']))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_routing_rejects_unsupported_profiles_excess_waypoints_and_invalid_coordinates(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $points = [['latitude' => 27.7, 'longitude' => 85.3], ['latitude' => 27.8, 'longitude' => 85.4]];
        $this->postJson(route('api.routes.calculate'), ['points' => $points, 'profile' => 'cycling'])->assertUnprocessable()->assertJsonValidationErrors('profile');
        $this->postJson(route('api.routes.calculate'), ['points' => array_fill(0, 11, $points[0]), 'profile' => 'driving'])->assertUnprocessable()->assertJsonValidationErrors('points');
        $this->postJson(route('api.routes.matrix'), ['points' => [['latitude' => 99, 'longitude' => 85]], 'profile' => 'driving'])->assertUnprocessable()->assertJsonValidationErrors(['points', 'points.0.latitude']);
        Http::assertNothingSent();
    }

    public function test_authenticated_provider_endpoints_return_normalized_forward_reverse_route_and_matrix_data(): void
    {
        $this->freezeTime();
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $location = ['display_name' => 'Kathmandu, Nepal', 'lat' => '27.7', 'lon' => '85.3', 'osm_type' => 'relation', 'osm_id' => 123, 'boundingbox' => ['27.6', '27.8', '85.2', '85.4']];
        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([$location]),
            'nominatim.openstreetmap.org/reverse*' => Http::response($location),
            'router.project-osrm.org/route/*' => Http::response(['code' => 'Ok', 'routes' => [['distance' => 1500, 'duration' => 300, 'geometry' => ['type' => 'LineString', 'coordinates' => [[85.3, 27.7], [85.4, 27.8]]], 'legs' => [['distance' => 1500, 'duration' => 300]]]], 'waypoints' => [['location' => [85.3, 27.7]], ['location' => [85.4, 27.8]]]]),
            'router.project-osrm.org/table/*' => Http::response(['code' => 'Ok', 'distances' => [[0, 1500], [1600, 0]], 'durations' => [[0, 300], [320, 0]]]),
        ]);
        $this->getJson(route('api.geocode.search', ['q' => 'Kathmandu']))->assertOk()->assertJsonPath('data.0.latitude', 27.7);
        $this->travel(2)->seconds();
        $this->getJson(route('api.geocode.reverse', ['latitude' => 27.7, 'longitude' => 85.3]))->assertOk()->assertJsonPath('data.name', 'Kathmandu, Nepal');
        $points = [['id' => 'origin', 'latitude' => 27.7, 'longitude' => 85.3], ['id' => 7, 'latitude' => 27.8, 'longitude' => 85.4]];
        $this->postJson(route('api.routes.calculate'), ['points' => $points, 'profile' => 'driving'])->assertOk()->assertJsonPath('data.distance_type', 'road')->assertJsonPath('data.distance_meters', 1500)->assertJsonPath('data.coordinates.0.id', 'origin');
        $this->travel(2)->seconds();
        $this->postJson(route('api.routes.matrix'), ['points' => $points, 'profile' => 'driving'])->assertOk()->assertJsonPath('data.distances.1.0', 1600)->assertJsonPath('data.duration_unit', 'seconds')->assertJsonPath('data.coordinates.1.id', 7);
        Http::assertSentCount(4);
    }

    public function test_route_optimization_orders_attractions_and_route_segments_return_each_connected_leg(): void
    {
        config(['geographic.providers.osrm.interval' => 0]);
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $points = [
            ['id' => 'origin', 'latitude' => 27.70, 'longitude' => 85.30],
            ['id' => 'attraction-1', 'latitude' => 27.71, 'longitude' => 85.31],
            ['id' => 'attraction-2', 'latitude' => 27.72, 'longitude' => 85.32],
            ['id' => 'destination', 'latitude' => 27.73, 'longitude' => 85.33],
        ];
        Http::fake([
            'router.project-osrm.org/table/*' => Http::response([
                'code' => 'Ok',
                'distances' => [[0, 100, 50, 500], [100, 0, 40, 100], [50, 40, 0, 80], [500, 100, 80, 0]],
                'durations' => [[0, 100, 50, 500], [100, 0, 40, 100], [50, 40, 0, 80], [500, 100, 80, 0]],
            ]),
            'router.project-osrm.org/route/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 2000, 'duration' => 240, 'geometry' => ['type' => 'LineString', 'coordinates' => [[85.30, 27.70], [85.31, 27.71], [85.32, 27.72]]], 'legs' => [
                    ['distance' => 1000, 'duration' => 120, 'steps' => [['geometry' => ['type' => 'LineString', 'coordinates' => [[85.30, 27.70], [85.31, 27.71]]]]]],
                    ['distance' => 1000, 'duration' => 120, 'steps' => [['geometry' => ['type' => 'LineString', 'coordinates' => [[85.31, 27.71], [85.32, 27.72]]]]]],
                ]]],
                'waypoints' => [['location' => [85.30, 27.70]], ['location' => [85.31, 27.71]], ['location' => [85.32, 27.72]]],
            ]),
        ]);

        $this->postJson(route('api.routes.optimize'), ['points' => $points, 'profile' => 'driving'])
            ->assertOk()
            ->assertJsonPath('data.order', ['origin', 'attraction-2', 'attraction-1', 'destination'])
            ->assertJsonPath('data.initial_order', ['origin', 'attraction-1', 'attraction-2', 'destination']);
        $this->travel(1)->seconds();
        $this->postJson(route('api.routes.segments'), ['points' => array_slice($points, 0, 3), 'profile' => 'driving'])
            ->assertOk()
            ->assertJsonCount(2, 'data.segments')
            ->assertJsonPath('data.segments.0.from', 'origin')
            ->assertJsonPath('data.segments.0.to', 'attraction-1')
            ->assertJsonPath('data.segments.1.from', 'attraction-1')
            ->assertJsonPath('data.segments.1.to', 'attraction-2');
    }

    public function test_walking_preview_and_optimization_use_the_pedestrian_provider(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $line = ['type' => 'LineString', 'coordinates' => [[85.3, 27.7], [85.31, 27.71]]];
        Http::fake([
            'routing.openstreetmap.de/routed-foot/route/*' => Http::response([
                'code' => 'Ok', 'routes' => [['distance' => 800, 'duration' => 600, 'geometry' => $line,
                    'legs' => [['distance' => 800, 'duration' => 600, 'steps' => [['geometry' => $line]]]]]],
                'waypoints' => [['location' => [85.3, 27.7]], ['location' => [85.31, 27.71]]],
            ]),
            'routing.openstreetmap.de/routed-foot/table/*' => Http::response([
                'code' => 'Ok', 'distances' => [[0, 800], [800, 0]], 'durations' => [[0, 600], [600, 0]],
            ]),
        ]);
        $payload = ['profile' => 'walking', 'points' => [
            ['id' => 'a', 'latitude' => 27.7, 'longitude' => 85.3],
            ['id' => 'b', 'latitude' => 27.71, 'longitude' => 85.31],
        ]];

        $this->postJson(route('api.routes.segments'), $payload)->assertOk()
            ->assertJsonPath('data.provider', 'osrm_foot')->assertJsonPath('data.duration_seconds', 600)
            ->assertJsonPath('data.segments.0.geometry', $line);
        $this->travel(2)->seconds();
        $this->postJson(route('api.routes.optimize'), $payload)->assertOk()
            ->assertJsonPath('data.provider', 'osrm_foot')->assertJsonPath('data.profile', 'walking')
            ->assertJsonPath('data.order', ['a', 'b']);
        Http::assertSentCount(2);
    }

    public function test_provider_failure_response_is_useful_and_local_discovery_stays_available(): void
    {
        config(['geographic.retries' => 0]);
        Http::preventStrayRequests();
        Http::fake(['nominatim.openstreetmap.org/search*' => Http::response([], 503)]);
        $this->place();
        $this->actingAs(User::factory()->create())->getJson(route('api.geocode.search', ['q' => 'Kathmandu']))->assertStatus(503)->assertJsonStructure(['message']);
        $this->getJson(route('api.places.search'))->assertOk()->assertJsonCount(1, 'data');
        Http::assertSentCount(1);
    }

    public function test_admin_can_create_edit_and_deactivate_destination_without_rewriting_its_identity(): void
    {
        $this->actingAs($this->admin());
        $input = ['name' => 'Pokhara', 'country_code' => 'np', 'destination_type' => 'city', 'latitude' => 28.2096, 'longitude' => 83.9856, 'is_active' => 1];
        $this->post(route('admin.geographic.destinations.store'), $input)->assertSessionHasNoErrors()->assertRedirect();
        $destination = Destination::where('slug', 'pokhara')->firstOrFail();
        $this->put(route('admin.geographic.destinations.update', $destination), array_merge($input, ['name' => 'Pokhara city', 'is_active' => 0]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('destinations', ['id' => $destination->id, 'slug' => 'pokhara', 'name' => 'Pokhara city', 'is_active' => 0]);
    }

    public function test_admin_history_review_and_source_comparison_render(): void
    {
        $place = $this->place(['osm_snapshot' => ['name' => 'Latest external name'], 'curated_fields' => ['name']]);
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.geographic.index'))->assertOk()->assertSee('Import history and progress')->assertSee('Import or synchronize OSM places');
        $this->get(route('admin.geographic.attractions.edit', $place))->assertOk()->assertSee('Latest external name')->assertSee('Protected fields: name');
        $this->get(route('admin.geographic.index', ['review' => 'incomplete']))->assertOk()->assertSee($place->name);
    }

    public function test_import_status_is_admin_only_and_retry_rejects_active_runs(): void
    {
        $place = $this->place();
        $run = OsmImportRun::create(['destination_id' => $place->destination_id, 'operation' => 'import', 'scope' => [], 'fingerprint' => str_repeat('a', 64), 'status' => 'running', 'counters' => ['created' => 4], 'attempts' => 1]);
        $this->actingAs(User::factory()->create())->getJson(route('admin.geographic.imports.status', $run))->assertForbidden();
        $this->actingAs($this->admin())->getJson(route('admin.geographic.imports.status', $run))->assertOk()->assertJsonPath('counters.created', 4)->assertJsonMissingPath('scope');
        $this->postJson(route('admin.geographic.imports.retry', $run))->assertConflict();
    }

    public function test_public_endpoint_throttles_repeated_requests(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson(route('api.places.search'))->assertOk();
        }
        $this->getJson(route('api.places.search'))->assertTooManyRequests();
    }

    public function test_attraction_policy_allows_only_active_admin_edits_and_active_traveler_saves(): void
    {
        $place = $this->place();
        $policy = new AttractionPolicy;
        $traveler = User::factory()->make();
        $admin = User::factory()->make();
        $admin->forceFill(['role' => 'admin']);
        $inactiveAdmin = User::factory()->make();
        $inactiveAdmin->forceFill(['role' => 'admin', 'is_active' => false]);
        $this->assertFalse($policy->update($traveler, $place));
        $this->assertTrue($policy->update($admin, $place));
        $this->assertFalse($policy->update($inactiveAdmin, $place));
        $this->assertTrue($policy->save($traveler, $place));
        $this->assertFalse($policy->save($admin, $place));
        $this->assertFalse($policy->save($inactiveAdmin, $place));
        $place->is_active = false;
        $this->assertFalse($policy->save($traveler, $place));
        $place->is_active = true;
        $place->destination->is_active = false;
        $this->assertFalse($policy->save($traveler, $place));
    }

    public function test_coordinate_edits_reject_lone_keys_and_preserve_or_clear_complete_pairs(): void
    {
        $place = $this->place();
        $destination = $place->destination;
        $this->actingAs($this->admin());
        $targets = [
            [route('admin.geographic.attractions.update', $place), $place, ['name' => 'Museum', 'destination_id' => $destination->id, 'verification_status' => 'unverified', 'is_active' => 1]],
            [route('admin.geographic.destinations.update', $destination), $destination, ['name' => 'Kathmandu', 'destination_type' => 'city', 'country_code' => 'NP', 'is_active' => 1]],
        ];
        foreach ($targets as [$url, $model, $base]) {
            foreach (['latitude', 'longitude'] as $field) {
                foreach ([null, 27.7] as $value) {
                    $missing = $field === 'latitude' ? 'longitude' : 'latitude';
                    $this->putJson($url, $base + [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($missing);
                    $this->assertSame('27.7172000', $model->fresh()->latitude);
                    $this->assertSame('85.3240000', $model->fresh()->longitude);
                }
            }
            $this->putJson($url, $base)->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame('27.7172000', $model->fresh()->latitude);
            $this->putJson($url, $base + ['latitude' => null, 'longitude' => null])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertNull($model->fresh()->latitude);
            $this->assertNull($model->fresh()->longitude);
        }
    }

    public function test_dashboard_saved_count_belongs_to_current_traveler_and_links_to_live_discovery(): void
    {
        $place = $this->place();
        $traveler = User::factory()->create();
        $other = User::factory()->create();
        $other->savedPlaces()->attach($place->id);
        $this->actingAs($traveler)->get(route('traveler.dashboard'))->assertOk()->assertSee('No saved places yet.')->assertDontSee('Destination discovery is coming soon.');
        $traveler->savedPlaces()->attach($place->id);
        $this->get(route('traveler.dashboard'))->assertOk()->assertSee('You have 1 saved place.')->assertSee(route('traveler.saved-places.index'), false)->assertSee(route('geographic.explore'), false)->assertDontSee('No saved places yet.');
    }
}
