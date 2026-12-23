<?php

namespace Tests\Feature;

use App\Http\Controllers\TrekController;
use App\Models\GenerationRun;
use App\Models\TrekkingRoute;
use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

class TrekRoutesTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2));
        Sleep::fake();
        $this->file = tempnam(sys_get_temp_dir(), 'treks').'.php';
        file_put_contents($this->file, '<?php return '.var_export([[
            'slug' => 'test-ridge-trek', 'name' => 'Test Ridge Trek', 'type' => 'trek', 'region' => 'Annapurna',
            'destination' => 'Nowhere', 'difficulty' => 'moderate', 'description' => 'A short test trek.',
            'season' => 'Autumn', 'permits' => 'ACAP permit', 'access' => 'Jeep from Pokhara',
            'stops' => [
                'Nayapul' => [28.2850, 83.7550, []],
                'Ulleri' => [28.3530, 83.7240, []],
                'Ghorepani' => [28.4000, 83.7000, []],
            ],
            'stages' => [
                [1, 'Nayapul', 'Ulleri', 300, 2020, 2020, 'walk', 'Stone steps.'],
                [2, 'Ulleri', 'Ghorepani', 240, 2860, 2860, 'walk', null],
                [3, 'Ghorepani', 'Ghorepani', 0, 2860, 3210, 'rest', 'Poon Hill sunrise.'],
            ],
        ]], true).';');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function import(): TrekkingRoute
    {
        // First stage: a plausible walking path. Second stage: the router snaps far away, so it is rejected.
        Http::fakeSequence('routing.openstreetmap.de/*')
            ->push($this->osrm([[83.7550, 28.2850], [83.7400, 28.3200], [83.7240, 28.3530]], 9800, [[83.7550, 28.2850], [83.7240, 28.3530]]))
            ->push($this->osrm([[83.9, 28.5], [83.91, 28.51]], 1500, [[83.9, 28.5], [83.91, 28.51]]));
        $this->artisan('catalog:import-treks', ['--file' => $this->file])->assertSuccessful();

        return TrekkingRoute::where('slug', 'test-ridge-trek')->with('stages')->firstOrFail();
    }

    private function osrm(array $line, float $meters, array $waypoints): array
    {
        return ['code' => 'Ok', 'routes' => [['distance' => $meters, 'duration' => 7200, 'geometry' => ['type' => 'LineString', 'coordinates' => $line],
            'legs' => [['distance' => $meters, 'duration' => 7200]]]],
            'waypoints' => array_map(fn ($point) => ['location' => $point, 'name' => ''], $waypoints)];
    }

    public function test_import_stores_walking_paths_and_falls_back_to_straight_lines(): void
    {
        $route = $this->import();

        $this->assertSame(3, $route->stages->count());
        $this->assertSame(3, $route->dayCount());
        $this->assertSame(3210, $route->max_altitude_m);
        [$first, $second, $rest] = $route->stages->all();
        $this->assertSame('walking_router', $first->geometry_source);
        $this->assertSame(9.8, $first->distance_km);
        $this->assertCount(3, $first->lineCoordinates());
        $this->assertSame('straight_line', $second->geometry_source);
        $this->assertNull($second->distance_km);
        $this->assertCount(2, $second->lineCoordinates());
        $this->assertSame('rest', $rest->travel_mode);
        $this->assertSame(9.8, $route->total_distance_km);
    }

    public function test_trek_pages_show_routes_and_stage_map(): void
    {
        $route = $this->import();

        $this->followingRedirects()->get(route('treks.index'))->assertOk()->assertSee('Test Ridge Trek')->assertSee('data-map-root', false);
        $this->get(route('treks.show', $route))->assertOk()
            ->assertSee('Nayapul → Ulleri')->assertSee('path not mapped, straight line shown')
            ->assertSee('Rest / acclimatisation at Ghorepani')->assertSee('ACAP permit');
        $this->actingAs(ItineraryFixture::traveler())->followingRedirects()->get(route('treks.index'))->assertOk()
            ->assertSee('Traveler navigation')->assertSee('workspace-header-shell', false)
            ->assertViewHas('mapConfig', fn ($config) => $config['trek']['routes'][0]['estimated'] === true);
        $this->get(route('treks.show', $route))->assertOk()->assertSee('Traveler navigation');
    }

    public function test_stage_map_keeps_intermediate_stops_rest_days_and_return_visits_in_order(): void
    {
        $route = $this->import();
        $map = TrekController::stageMap($route);
        $this->assertSame(['Nayapul', 'Ulleri', 'Ghorepani', 'Ghorepani'], array_column($map['stops'], 'name'));
        $this->assertSame([1, 2, 3, 4], array_column($map['stops'], 'number'));
        $this->assertSame('Rest / acclimatisation', $map['stops'][3]['kind']);
        $this->assertSame([2, 3, 4], array_column($map['stages'], 'to_stop'));

        $route->stages->last()->update(['travel_mode' => 'walk', 'to_name' => 'Nayapul', 'to_latitude' => 28.285, 'to_longitude' => 83.755]);
        $route->load('stages');
        $map = TrekController::stageMap($route);
        $this->assertSame(['Nayapul', 'Ulleri', 'Ghorepani', 'Nayapul'], array_column($map['stops'], 'name'));
        $this->get(route('treks.show', $route))->assertOk()->assertSee('All itinerary stops')
            ->assertSee('4. Nayapul')->assertSee('data-trek-stage', false);
    }

    public function test_geometry_refresh_routes_through_named_waypoints_without_replacing_stage_records(): void
    {
        Http::preventStrayRequests();
        $this->artisan('catalog:import-treks', ['--file' => $this->file, '--no-geometry' => true])->assertSuccessful();
        $route = TrekkingRoute::where('slug', 'test-ridge-trek')->with('stages')->firstOrFail();
        $ids = $route->stages->pluck('id')->all();
        $data = require $this->file;
        $data[0]['stops']['Forest monastery'] = [28.32, 83.74, []];
        $data[0]['via'] = ['Nayapul|Ulleri' => ['Forest monastery']];
        file_put_contents($this->file, '<?php return '.var_export($data, true).';');
        $response = $this->osrm([[83.755, 28.285], [83.74, 28.32], [83.724, 28.353]], 9800,
            [[83.755, 28.285], [83.74, 28.32], [83.724, 28.353]]);
        $response['routes'][0]['legs'] = [['distance' => 4900, 'duration' => 3600], ['distance' => 4900, 'duration' => 3600]];
        Http::fakeSequence('routing.openstreetmap.de/*')->push($response)
            ->push($this->osrm([[83.724, 28.353], [83.7, 28.4]], 6000, [[83.724, 28.353], [83.7, 28.4]]));
        $this->travel(2)->seconds();

        $this->artisan('catalog:import-treks', ['--file' => $this->file, '--geometry-only' => true])->assertSuccessful();

        $route->load('stages');
        $this->assertSame($ids, $route->stages->pluck('id')->all());
        $this->assertSame('Forest monastery', $route->stages->first()->geometry_json['trail_stops'][0]['name']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '83.7400000,28.3200000'));
    }

    public function test_sourced_trail_waypoints_are_numbered_between_the_stage_endpoints(): void
    {
        $route = $this->import();
        $stage = $route->stages->first();
        $geometry = $stage->geometry_json;
        $geometry['trail_stops'] = [['name' => 'Forest monastery', 'latitude' => 28.32, 'longitude' => 83.74]];
        $stage->update(['geometry_json' => $geometry]);
        $route->load('stages');

        $map = TrekController::stageMap($route);

        $this->assertSame(['Nayapul', 'Forest monastery', 'Ulleri', 'Ghorepani', 'Ghorepani'], array_column($map['stops'], 'name'));
        $this->assertSame(['Forest monastery'], $map['stages'][0]['via']);
        $this->assertSame(3, $map['stages'][0]['to_stop']);
        $this->assertNotEmpty($map['trail_points']);
        $this->assertSame([1], array_values(array_unique(array_column($map['trail_points'], 'day'))));
    }

    public function test_trekking_trip_generates_a_day_by_day_stage_plan(): void
    {
        $route = $this->import();
        $traveler = ItineraryFixture::traveler();
        $this->actingAs($traveler);

        $this->post(route('treks.plan', $route))->assertRedirect()->assertSessionHasNoErrors();
        $trip = Trip::latest('id')->firstOrFail();
        $this->assertSame('trekking', $trip->trip_type);
        $this->assertSame($route->id, $trip->trekking_route_id);
        $this->assertSame(4, (int) $trip->start_date->diffInDays($trip->end_date) + 1, 'High treks get one spare day.');
        $this->get(route('traveler.trips.show', $trip))->assertOk()->assertSee('Test Ridge Trek')->assertDontSee('Choose a trekking or hiking route');

        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision, 'idempotency_key' => (string) Str::uuid()])
            ->assertRedirect()->assertSessionHasNoErrors();
        Queue::connection('itineraries')->pop()->fire();
        $run = GenerationRun::where('trip_id', $trip->id)->latest('id')->firstOrFail();
        $this->assertSame('succeeded', $run->status, json_encode($run->diagnostics));

        $days = DB::table('itinerary_days')->where('itinerary_version_id', $run->result_version_id)->orderBy('day_number')->get();
        $this->assertSame(['trek_stage', 'trek_stage', 'rest', 'rest'], $days->pluck('day_type')->all());
        $this->assertSame('Nayapul → Ulleri', $days[0]->title);
        $this->assertStringStartsWith('Rest and acclimatisation day at Ghorepani', $days[2]->title);
        $this->assertStringStartsWith('Spare day at Ghorepani', $days[3]->title);
        $segments = DB::table('itinerary_route_segments')->where('itinerary_version_id', $run->result_version_id)->orderBy('id')->get();
        $this->assertSame(['available', 'estimated'], $segments->pluck('route_status')->all());
        $this->assertSame(['osrm_foot', 'straight_line'], $segments->pluck('routing_provider')->all());
        $this->assertSame(300.0, (float) $segments[0]->duration_minutes);
        $this->assertSame(0.0, (float) DB::table('itinerary_versions')->where('id', $run->result_version_id)->value('total_estimated_cost'));

        $this->get(route('traveler.itineraries.show', [$trip, $run->result_version_id]))->assertOk()
            ->assertSee('Trek summary')->assertSee('Ulleri')->assertDontSee('data-save-itinerary', false);
    }

    public function test_trek_trip_needs_a_route_and_enough_days(): void
    {
        $route = $this->import();
        $this->actingAs(ItineraryFixture::traveler());
        $this->post(route('treks.plan', $route));
        $trip = Trip::latest('id')->firstOrFail();
        $trip->forceFill(['end_date' => $trip->start_date->copy()->addDay()])->save();

        $this->get(route('traveler.trips.show', $trip))->assertSee('Test Ridge Trek takes 3 days');
        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('generation');
    }
}
