<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\Destination;
use App\Models\GenerationRun;
use App\Models\TransportMode;
use App\Models\Trip;
use App\Models\User;
use App\Services\Planning\ItineraryRoadFares;
use App\Services\Planning\SegmentTravelMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

/** What a traveller does with a generated plan, and that the saved numbers are those of the accepted timetable. */
class ItineraryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private array $catalog;

    private bool $offline = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(6, 0));
        config(['geographic.providers.osrm.url' => 'https://workflow.example', 'geographic.providers.osrm_foot.url' => 'https://foot.example',
            'geographic.providers.osrm.interval' => 0, 'geographic.providers.osrm_foot.interval' => 0, 'geographic.retries' => 0]);
        Cache::flush();
        Sleep::fake(syncWithCarbon: true);
        Http::preventStrayRequests();
        // 40 km/h over the straight line; going south is a tenth slower, so direction matters.
        Http::fake(fn (Request $request) => $this->offline ? Http::response([], 503) : Http::response($this->table($request)));
        $this->catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
    }

    public function test_every_day_start_on_the_page_can_be_sent_back_when_a_travel_day_starts_early(): void
    {
        $run = $this->longTrip();
        $summary = $this->summary($run->result_version_id);
        $starts = array_map(fn ($day) => $day['start'], $summary['days']);
        $this->assertLessThan('08:00', min($starts), 'The fixture needs a travel day that starts before the usual hours.');

        $edited = $this->edit($run, ['day_starts' => $starts])->assertOk()->json('version_id');

        $this->assertSame($starts, array_map(fn ($day) => $day['start'], $this->summary($edited)['days']));
    }

    public function test_a_visit_whose_length_was_changed_can_still_be_removed(): void
    {
        $run = $this->generate($this->trip([$this->city()]));
        $orders = $this->orders($run->result_version_id);
        $date = array_key_first($orders);
        $changed = $orders[$date][0];
        $edited = $this->edit($run, ['durations' => [$changed => 75], 'locks' => [$changed => '10:00']])->assertOk()->json('version_id');
        $this->assertSame([$changed => 75], $this->summary($edited)['visit_durations']);

        array_shift($orders[$date]);
        $second = $this->edit($this->runOf($edited), ['orders' => $orders, 'removed' => [$changed]])->assertOk()->json('version_id');

        $summary = $this->summary($second);
        $this->assertSame([], $summary['visit_durations']);
        $this->assertSame([], $summary['locks']);
        $this->assertSame([$changed], $summary['removed_by_you']);
    }

    public function test_a_place_removed_by_hand_does_not_return_when_the_trip_is_generated_again(): void
    {
        $trip = $this->trip([$city = $this->city()]);
        $place = Attraction::where('destination_id', $city->id)->orderBy('id')->firstOrFail();
        $this->choose($trip, [$place]);
        $run = $this->generate($trip);
        $id = 'place-'.$place->id;
        $orders = $this->orders($run->result_version_id);
        $this->assertContains($id, array_merge(...array_values($orders)));
        $kept = array_map(fn ($ids) => array_values(array_diff($ids, [$id])), $orders);
        $this->edit($run, ['orders' => $kept, 'removed' => [$id]])->assertOk();

        $trip->increment('input_revision');
        $again = $this->generate($trip->refresh());

        $this->assertNotContains($id, array_merge(...array_values($this->orders($again->result_version_id))));
        $this->assertSame([$id], $this->summary($again->result_version_id)['removed_by_you']);
        $this->get(route('traveler.itineraries.show', [$trip, $again->result_version_id]))->assertOk()
            ->assertSee('Saved choices not in this itinerary')->assertSee('You removed it from an earlier itinerary');

        // Marking it as a must-visit is a new wish, so it is planned again.
        $this->choose($trip, [$place], 'must_visit');
        $wanted = $this->generate($trip->refresh());
        $this->assertContains($id, array_merge(...array_values($this->orders($wanted->result_version_id))));
        $this->assertSame([], $this->summary($wanted->result_version_id)['removed_by_you']);
    }

    public function test_the_reason_a_place_was_left_out_survives_an_edit(): void
    {
        $trip = $this->trip([$city = $this->city()]);
        $place = Attraction::where('destination_id', $city->id)->orderBy('id')->firstOrFail();
        $place->update(['entrance_fee' => '80000.00']);
        $this->choose($trip, [$place]);
        $run = $this->generate($trip);
        $omission = collect($run->diagnostics['omissions'])->firstWhere('visit', 'place-'.$place->id);
        $this->assertNotNull($omission);

        $edited = $this->edit($run)->assertOk()->json('version_id');

        $this->assertEquals($omission, collect($this->runOf($edited)->diagnostics['omissions'])->firstWhere('visit', 'place-'.$place->id));
        $this->get(route('traveler.itineraries.show', [$trip, $edited]))->assertOk()->assertSee($place->name)->assertDontSee('It is not scheduled.');
    }

    public function test_optimizing_a_day_saves_and_shows_the_numbers_before_and_after(): void
    {
        $run = $this->generate($this->trip([$this->city()]));
        $orders = $this->orders($run->result_version_id);
        $date = array_key_first($orders);
        $this->assertCount(5, $orders[$date]);
        [$a, $b, $c, $d, $e] = $orders[$date];
        $orders[$date] = [$d, $a, $e, $b, $c];
        $mixed = $this->edit($run, ['orders' => $orders])->assertOk()->json('version_id');
        $before = $this->dayTravel($mixed, $date);

        $optimized = $this->edit($this->runOf($mixed), ['optimize_date' => $date])->assertOk()->json('version_id');

        $summary = $this->summary($optimized);
        $result = $summary['optimization'];
        $this->assertTrue($result['improved']);
        $this->assertSame([$orders[$date], $this->orders($optimized)[$date]], [$result['before']['order'], $result['after']['order']]);
        $this->assertSame($before, array_intersect_key($result['before'], $before));
        $this->assertSame($this->dayTravel($optimized, $date), array_intersect_key($result['after'], $before));
        $this->assertLessThan($before['travel_seconds'], $result['after']['travel_seconds']);
        $this->assertNotEmpty($result['swaps']);
        $dayId = DB::table('itinerary_days')->where('itinerary_version_id', $optimized)->where('itinerary_date', $date)->value('id');
        $page = $this->get(route('traveler.itineraries.show', [$run->trip_id, $optimized, 'date' => $date]))->assertOk()
            ->assertSee('Shorter travel time found')->assertSee('Order before')->assertSee('Order now');
        $this->assertStringContainsString('"initialDay":"'.$dayId.'"', html_entity_decode($page->getContent()));

        // A second try has nothing left to gain and says so.
        $same = $this->edit($this->runOf($optimized), ['optimize_date' => $date])->assertOk()->json('version_id');
        $this->assertFalse($this->summary($same)['optimization']['improved']);
        $this->get(route('traveler.itineraries.show', [$run->trip_id, $same]))->assertOk()
            ->assertSee('No shorter order was found')->assertDontSee('Shorter travel time found');
    }

    public function test_saved_segments_costs_and_totals_are_those_of_the_validated_timeline(): void
    {
        $run = $this->longTrip();
        foreach ([$run->result_version_id, $this->edit($run)->assertOk()->json('version_id')] as $version) {
            $this->assertTotalsMatch($version);
        }
        $this->assertNotEmpty(array_filter(array_column($this->summary($run->result_version_id)['days'], 'via')), 'The fixture spans a journey of several days.');
    }

    public function test_an_unavailable_road_service_leaves_the_itinerary_as_it_was(): void
    {
        $run = $this->generate($this->trip([$this->city()]));
        $orders = array_map(array_reverse(...), $this->orders($run->result_version_id));
        $this->offline = true;
        Cache::flush();

        $this->edit($run, ['orders' => $orders])->assertUnprocessable()
            ->assertJsonPath('errors.edits.0', fn ($message) => str_contains($message, 'unavailable') && str_contains($message, 'No proposal was saved'));

        $this->assertDatabaseCount('itinerary_versions', 1);
        $this->assertDatabaseCount('generation_runs', 1);
    }

    public function test_the_page_keeps_a_fixed_time_and_puts_travel_before_waiting(): void
    {
        $run = $this->generate($this->trip([$this->city()]));
        $orders = $this->orders($run->result_version_id);
        $date = array_key_first($orders);
        $id = $orders[$date][1];
        $visit = collect($this->summary($run->result_version_id)['timeline'][$date])->firstWhere('id', $id);
        $fixed = now('Asia/Kathmandu')->setTimestamp(intdiv($visit['start'], 60) * 60 + 1200)->format('H:i');

        $edited = $this->edit($run, ['locks' => [$id => $fixed]])->assertOk()->json('version_id');

        $html = $this->get(route('traveler.itineraries.show', [$run->trip_id, $edited]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-visit-start value="'.$fixed.'"/', $html);
        $day = Str::between($html, 'data-edit-list="'.$date.'"', '</ol>');
        $wait = strpos($day, 'Wait for opening') ?: strpos($day, 'Free time');
        $visitCard = strpos($day, 'data-visit-id="'.$id.'"');
        $this->assertNotFalse($wait);
        $lastTravel = strrpos(substr($day, 0, $wait), 'itinerary-transfer');
        $this->assertStringNotContainsString('itinerary-transfer', substr($day, $visitCard, strpos($day, '</li>', $visitCard) - $visitCard));
        $this->assertGreaterThan(strpos($day, 'data-visit-id="'.$orders[$date][0].'"'), $lastTravel);
    }

    public function test_walking_routes_from_the_path_router_are_not_called_estimates_or_roads(): void
    {
        config(['geographic.osrm.profiles' => ['driving', 'walking']]);
        TransportMode::whereKey($this->catalog['mode']->id)->update(['routing_profile' => 'walking', 'mode_code' => 'walking', 'name' => 'Walking']);
        $run = $this->generate($this->trip([$this->city()]));

        $legs = DB::table('itinerary_route_segments')->where('itinerary_version_id', $run->result_version_id)->get();
        $this->assertNotEmpty($legs);
        $this->assertSame([['available', 'osrm_foot', 'walking']], $legs->map(fn ($leg) => [$leg->route_status, $leg->routing_provider, $leg->routing_profile])->unique()->values()->all());
        $this->get(route('traveler.itineraries.show', [$run->trip_id, $run->result_version_id]))->assertOk()
            ->assertSee('on mapped paths')->assertDontSee('km by road');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'workflow.example'));
    }

    public function test_road_and_estimated_parts_of_one_plan_keep_their_own_source(): void
    {
        config(['geographic.max_matrix_points' => 3]);
        $input = ['mode' => ['code' => 'car', 'profile' => 'driving'], 'rates' => [], 'travelers' => 1, 'currency' => 'NPR', 'destinations' => []];
        $point = fn (float $lat) => ['label' => 'x', 'latitude' => $lat, 'longitude' => 85.3, 'destination' => 'region-1'];
        $points = ['region-1' => $point(27.70), 'a' => $point(27.71), 'b' => $point(27.72), 'c' => $point(27.73), 'd' => $point(27.74)];
        $day = ['origin' => 'region-1', 'endpoint' => 'region-1', 'breaks' => []];
        $days = ['2026-12-10' => $day, '2026-12-11' => $day];
        foreach ([[1, 'first'], [2, 'second']] as [$failing, $case]) {
            Cache::flush();
            $calls = 0;
            Http::swap(new Factory);
            Http::fake(function (Request $request) use (&$calls, $failing) {
                return ++$calls === $failing ? Http::response(['code' => 'NoTable'], 400) : Http::response($this->table($request));
            });
            [$matrix, $evidence] = app(SegmentTravelMatrix::class)->forOrders($input, $points, $days, ['2026-12-10' => ['a', 'b'], '2026-12-11' => ['c', 'd']]);
            [$estimated, $road] = $failing === 1 ? [['a', 'b'], ['c', 'd']] : [['c', 'd'], ['a', 'b']];
            $this->assertSame('road', $matrix->source['distance_type'], "The {$case} part failed.");
            $this->assertTrue($evidence[$estimated[0]][$estimated[1]]['estimated']);
            $this->assertArrayNotHasKey('estimated', $evidence[$road[0]][$road[1]]);
            $this->assertSame('unknown', $matrix->status('a', 'c'), 'Places never compared stay unknown.');
        }
    }

    public function test_an_unreachable_leg_stays_unreachable_and_is_never_zero(): void
    {
        $this->swapTable(function (array $table) {
            $table['distances'][0][1] = $table['durations'][0][1] = null;

            return $table;
        });
        $point = fn (float $lat) => ['label' => 'x', 'latitude' => $lat, 'longitude' => 85.3, 'destination' => 'region-1'];
        [$matrix, $evidence] = app(ItineraryRoadFares::class)->matrix(['mode' => ['code' => 'car', 'profile' => 'driving'], 'rates' => [], 'travelers' => 1,
            'currency' => 'NPR', 'destinations' => []], ['a' => $point(27.70), 'b' => $point(27.71)], []);

        $this->assertNull($evidence['a']['b']);
        $this->assertSame(['unreachable', 'supported', 'unknown'], [$matrix->status('a', 'b'), $matrix->status('b', 'a'), $matrix->status('a', 'c')]);
        $this->assertNull($matrix->leg('a', 'b'));
        $this->assertNull($matrix->leg('a', 'c'));
    }

    public function test_the_route_preview_never_returns_a_longer_order_than_the_one_asked_for(): void
    {
        $this->actingAs(User::factory()->create());
        // The nearest place first (b) leads into a trap that one reversal cannot leave cheaply.
        $seconds = [[0, 100, 90, 100, 900], [900, 0, 900, 100, 900], [900, 400, 0, 100, 100], [900, 900, 100, 0, 400], [900, 900, 900, 900, 0]];
        $this->swapTable(fn (array $table) => ['distances' => $seconds, 'durations' => $seconds] + $table);
        $points = array_map(fn ($id, $index) => ['id' => $id, 'latitude' => 27.70 + $index / 100, 'longitude' => 85.3], ['s', 'a', 'b', 'c', 'e'], range(0, 4));

        // s, a, c, b, e is 400 s.
        $asked = [$points[0], $points[1], $points[3], $points[2], $points[4]];
        $reordered = [[0, 100, 100, 90, 900], [900, 0, 100, 900, 900], [900, 900, 0, 100, 400], [900, 400, 100, 0, 100], [900, 900, 900, 900, 0]];
        $this->swapTable(fn (array $table) => ['distances' => $reordered, 'durations' => $reordered] + $table);
        $data = $this->postJson(route('api.routes.optimize'), ['points' => $asked, 'profile' => 'driving'])->assertOk()->json('data');

        $this->assertEquals(400, $data['initial_duration_seconds']);
        $this->assertLessThanOrEqual($data['initial_duration_seconds'], $data['optimized_duration_seconds']);
        $this->assertSame(['s', 'e'], [$data['order'][0], $data['order'][4]]);
    }

    public function test_optimizing_saved_choices_may_change_the_first_and_last_stop(): void
    {
        $this->actingAs(User::factory()->create());
        // Museum and monastery are neighbours in Ghandruk; Landruk is across the valley.
        $seconds = [[0, 3060, 180], [3100, 0, 3120], [170, 3110, 0]];
        $meters = [[0, 3840, 200], [3840, 0, 3880], [200, 3880, 0]];
        $this->swapTable(fn (array $table) => ['distances' => $meters, 'durations' => $seconds] + $table);
        $points = array_map(fn ($id, $index) => ['id' => $id, 'latitude' => 28.37 + $index / 100, 'longitude' => 83.8], ['museum', 'landruk', 'monastery'], range(0, 2));

        $data = $this->postJson(route('api.routes.optimize'), ['points' => $points, 'profile' => 'walking', 'free_ends' => true])->assertOk()->json('data');

        $this->assertSame(['monastery', 'museum', 'landruk'], $data['order']);
        $this->assertEquals([6180, 3230], [$data['initial_duration_seconds'], $data['optimized_duration_seconds']]);
        $this->assertEquals([7720, 4040], [$data['initial_distance_meters'], $data['optimized_distance_meters']]);

        // An order that is already shortest is not turned around for a rounding difference.
        $seconds = [[0, 0.1, 9], [0.1, 0, 0.7], [9, 0.7 - 1e-9, 0]];
        $this->swapTable(fn (array $table) => ['distances' => $seconds, 'durations' => $seconds] + $table);
        $same = $this->postJson(route('api.routes.optimize'), ['points' => $points, 'profile' => 'walking', 'free_ends' => true])->assertOk()->json('data');
        $this->assertSame($same['initial_order'], $same['order']);
    }

    public function test_the_route_preview_reports_an_impossible_requested_order_instead_of_failing(): void
    {
        $this->actingAs(User::factory()->create());
        $seconds = [[0, null, 100, 100], [100, 0, 100, 100], [100, 100, 0, 100], [100, 100, 100, 0]];
        $this->swapTable(fn (array $table) => ['distances' => $seconds, 'durations' => $seconds] + $table);
        $points = array_map(fn ($id, $index) => ['id' => $id, 'latitude' => 27.70 + $index / 100, 'longitude' => 85.3], ['s', 'a', 'b', 'e'], range(0, 3));

        $data = $this->postJson(route('api.routes.optimize'), ['points' => $points, 'profile' => 'driving'])->assertOk()->json('data');

        $this->assertNull($data['initial_duration_seconds']);
        $this->assertSame(['s', 'b', 'a', 'e'], $data['order']);
        $this->assertEquals(300, $data['optimized_duration_seconds']);
    }

    /** Stored legs, stops and prices against the timeline and the independent validation. */
    private function assertTotalsMatch(int $id): void
    {
        $version = DB::table('itinerary_versions')->find($id);
        $summary = $this->summary($id);
        $this->assertSame('feasible', $summary['validation']['status']);
        $meters = $moving = $cost = 0;
        foreach ($summary['timeline'] as $date => $events) {
            $dayMeters = $dayMoving = 0;
            foreach ($events as $event) {
                if ($event['type'] !== 'travel') {
                    continue;
                }
                $leg = $summary['matrix'][$event['from']][$event['to']];
                $this->assertSame((int) ceil($leg['seconds']), $event['end'] - $event['start']);
                $still = array_sum(array_column(array_filter($leg['stops'] ?? [], fn ($stop) => ! isset($stop['meters'])), 'seconds'));
                if (isset($leg['stops'])) {
                    $this->assertSame($event['end'] - $event['start'], array_sum(array_column($leg['stops'], 'seconds')));
                    $this->assertEquals($leg['meters'], array_sum(array_column($leg['stops'], 'meters')));
                }
                $dayMeters += $leg['meters'];
                $dayMoving += $event['end'] - $event['start'] - $still;
                $cost += $leg['dated_fares'][$date]['cost_minor'] ?? 0;
            }
            $legs = DB::table('itinerary_route_segments as leg')->join('itinerary_stops as stop', 'stop.id', '=', 'leg.to_stop_id')
                ->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
                ->where('day.itinerary_version_id', $id)->where('day.itinerary_date', $date)->get(['leg.*']);
            $this->assertEqualsWithDelta($dayMeters / 1000, $legs->sum('distance_km'), 0.0006 * max(1, $legs->count()), $date);
            $this->assertEqualsWithDelta($dayMoving / 60, $legs->sum('duration_minutes'), 0.006 * max(1, $legs->count()), $date);
            $meters += $dayMeters;
            $moving += $dayMoving;
        }
        $this->assertEqualsWithDelta($meters / 1000, $version->total_distance_km, 0.006);
        $this->assertSame((int) ceil($moving / 60), (int) $version->total_travel_minutes);
        $fees = DB::table('expense_estimates')->where('itinerary_version_id', $id)->where('category', 'entrance_fee')->sum('total_cost');
        $this->assertEquals($summary['validation']['total_cost_minor'], round(100 * $fees) + $cost);
        $this->assertEquals($summary['validation']['total_cost_minor'], round(100 * $version->total_estimated_cost));
        $this->assertEquals($version->total_estimated_cost, DB::table('expense_estimates')->where('itinerary_version_id', $id)->sum('total_cost'));
        $this->assertEquals($version->total_estimated_cost, DB::table('itinerary_days')->where('itinerary_version_id', $id)->sum('estimated_cost'));
        $this->assertSame(1, collect($summary['days'])->filter(fn ($day) => ($day['via']['part'] ?? null) === 1)->count());
    }

    private function dayTravel(int $version, string $date): array
    {
        $summary = $this->summary($version);
        $total = ['travel_seconds' => 0, 'meters' => 0.0, 'cost_minor' => 0];
        foreach ($summary['timeline'][$date] as $event) {
            if ($event['type'] === 'travel') {
                $leg = $summary['matrix'][$event['from']][$event['to']];
                $total['travel_seconds'] += $event['end'] - $event['start'];
                $total['meters'] += $leg['meters'];
                $total['cost_minor'] += $leg['dated_fares'][$date]['cost_minor'];
            }
        }
        $total['meters'] = (int) round($total['meters']);

        return $total;
    }

    private function longTrip(): GenerationRun
    {
        $far = ItineraryFixture::destination('Farwest', 'city', 28.95, 76.9, 6);

        return $this->generate($this->trip([$this->city(), $far], ['trip_type' => 'intercity', 'end_date' => '2026-12-14', 'route_type' => 'open']));
    }

    private function city(): Destination
    {
        return ItineraryFixture::destination('Kathmandu', 'city', 27.70, 85.32, 12);
    }

    private function trip(array $destinations, array $overrides = []): Trip
    {
        $this->post(route('traveler.trips.store'), ItineraryFixture::draft($this->catalog, array_replace([
            'start_date' => '2026-12-05', 'end_date' => '2026-12-06', 'destination_ids' => array_map(fn ($destination) => $destination->id, $destinations),
            'budget_amount' => '90000.00', 'daily_start_time' => '08:00', 'daily_end_time' => '18:00',
            'start_latitude' => (string) $destinations[0]->latitude, 'start_longitude' => (string) $destinations[0]->longitude,
        ], $overrides)))->assertRedirect()->assertSessionHasNoErrors();

        return Trip::latest('id')->firstOrFail();
    }

    private function choose(Trip $trip, array $places, string $priority = 'preferred'): void
    {
        $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => $trip->refresh()->input_revision, 'stops' => array_map(
            fn (Attraction $place) => ['attraction_id' => $place->id, 'preference_type' => $priority, 'is_selected' => true], $places)])->assertOk();
        $trip->refresh();
    }

    private function generate(Trip $trip): GenerationRun
    {
        $this->travel(5)->seconds();
        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision, 'idempotency_key' => (string) Str::uuid(),
            'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id')])->assertRedirect()->assertSessionHasNoErrors();
        Queue::connection('itineraries')->pop()->fire();
        $run = GenerationRun::where('trip_id', $trip->id)->latest('id')->firstOrFail();
        $this->assertSame('completed', $run->status, json_encode($run->diagnostics['reasons'] ?? null));

        return $run;
    }

    private function edit(GenerationRun $run, array $changes = [])
    {
        $this->travel(5)->seconds();

        return $this->postJson(route('traveler.itineraries.edit', [$run->trip_id, $run->result_version_id]), $changes + [
            'input_revision' => $run->input_revision, 'generation_head' => GenerationRun::where('trip_id', $run->trip_id)->max('id'),
            'orders' => $this->orders($run->result_version_id)]);
    }

    private function runOf(int $version): GenerationRun
    {
        return GenerationRun::where('result_version_id', $version)->sole();
    }

    private function summary(int $version): array
    {
        return json_decode(DB::table('itinerary_versions')->where('id', $version)->value('algorithm_summary_json'), true);
    }

    private function orders(int $version): array
    {
        return array_map(fn ($events) => array_values(array_column(array_filter($events, fn ($event) => $event['type'] === 'visit'), 'id')),
            $this->summary($version)['timeline']);
    }

    private function swapTable(callable $change): void
    {
        Cache::flush();
        Http::swap(new Factory);
        Http::fake(fn (Request $request) => Http::response($change($this->table($request))));
    }

    private function table(Request $request): array
    {
        $points = array_map(fn ($pair) => array_map(floatval(...), explode(',', $pair)),
            explode(';', urldecode(basename(parse_url($request->url(), PHP_URL_PATH)))));
        $meters = array_map(fn ($a) => array_map(fn ($b) => round(111_000 * hypot($a[1] - $b[1], ($a[0] - $b[0]) * 0.885)), $points), $points);
        $seconds = [];
        foreach ($meters as $from => $row) {
            foreach ($row as $to => $value) {
                $seconds[$from][$to] = round($value * 0.09 * ($points[$to][1] < $points[$from][1] ? 1.1 : 1));
            }
        }

        return ['code' => 'Ok', 'distances' => $meters, 'durations' => $seconds];
    }
}
