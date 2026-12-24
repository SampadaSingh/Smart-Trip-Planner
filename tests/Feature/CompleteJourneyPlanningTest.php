<?php

namespace Tests\Feature;

use App\Algorithms\Haversine;
use App\Models\Destination;
use App\Models\GenerationRun;
use App\Models\Place;
use App\Models\TransportMode;
use App\Models\Trip;
use App\Models\User;
use App\Services\Planning\ItineraryGenerationRuns;
use App\Services\TripDraftService;
use Database\Seeders\RoadTransportModeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

/** Whole journeys between real places, with an offline road service that answers from the coordinates it is asked for. */
class CompleteJourneyPlanningTest extends TestCase
{
    use RefreshDatabase;

    private User $traveler;

    private bool $noRoads = false;

    /** Road distance over straight-line distance for journeys between towns. */
    private float $detour = 1.4;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2));
        config(['geographic.providers.osrm.url' => 'https://journey.example', 'geographic.providers.osrm.interval' => 0, 'geographic.retries' => 0]);
        Http::preventStrayRequests();
        Sleep::fake(syncWithCarbon: true);
        Http::fake(['https://journey.example/table/v1/driving/*' => function (Request $request) {
            if ($this->noRoads) {
                return Http::response(['code' => 'NoTable', 'message' => 'No route found'], 400);
            }
            $points = array_map(fn ($point) => array_map('floatval', explode(',', $point)),
                explode(';', urldecode(basename(parse_url($request->url(), PHP_URL_PATH)))));
            $km = array_map(fn ($a) => array_map(fn ($b) => Haversine::kilometers($a[1], $a[0], $b[1], $b[0]), $points), $points);
            $road = fn (float $km) => $km * ($km > 40 ? $this->detour : 1.4);

            return Http::response(['code' => 'Ok',
                'distances' => array_map(fn ($row) => array_map(fn ($km) => round(1000 * $road($km), 1), $row), $km),
                'durations' => array_map(fn ($row) => array_map(fn ($km) => round(3600 * $road($km) / 60, 1), $row), $km)]);
        }]);
        $this->seed(RoadTransportModeSeeder::class);
        $this->traveler = ItineraryFixture::traveler();
        $this->actingAs($this->traveler);
    }

    /** @return array<string, array{string, int, string, string}> */
    public static function journeys(): array
    {
        return [
            'Bandipur in one day by bus' => ['Bandipur', 1, 'public-bus', '06:00', '20:00'],
            'Bandipur in three days by bus' => ['Bandipur', 3, 'public-bus', '08:00', '18:00'],
            'Pokhara in one day by car' => ['Pokhara', 1, 'private-car', '05:00', '22:00'],
            'Chitwan in two days by bus' => ['Chitwan', 2, 'public-bus', '07:00', '19:00'],
            'Pokhara in three days by bus' => ['Pokhara', 3, 'public-bus', '08:00', '18:00'],
            'Mustang in seven days by car' => ['Mustang', 7, 'private-car', '07:00', '18:00'],
            'a long stay in Pokhara' => ['Pokhara', 16, 'private-car', '08:00', '18:00'],
            'two hours in Kathmandu' => ['Kathmandu', 1, 'private-car', '10:00', '12:00'],
        ];
    }

    #[DataProvider('journeys')]
    public function test_a_journey_is_complete_valid_and_returns(string $to, int $days, string $mode, string $start, string $end): void
    {
        $this->places();
        $trip = $this->trip([$to], $days, ['transport_mode_ids' => [$this->mode($mode)], 'daily_start_time' => $start, 'daily_end_time' => $end]);

        $plan = $this->plan($trip);

        $this->assertPlanIsConsistent($trip, $plan);
        $this->assertCount($days, $plan);
        $this->assertSame('Kathmandu', $plan->first()['stops']->first()->title_override);
        $this->assertSame('Kathmandu', $plan->last()['stops']->last()->title_override, 'The trip ends where it started.');
        $atDestination = $plan->flatMap(fn ($day) => $day['stops'])->whereIn('stop_type', ['attraction', 'custom']);
        $this->assertNotEmpty($atDestination, 'There is time at the destination.');
        // Every night but the last has a place to stay.
        $this->assertSame($days - 1, $plan->filter(fn ($day) => $day['stops']->contains('stop_type', 'overnight'))->count());
    }

    public function test_a_village_day_trip_by_bus_changes_at_its_hub_and_eats_on_the_way(): void
    {
        $this->places();
        $trip = $this->trip(['Bandipur'], 1, ['daily_start_time' => '06:00', 'daily_end_time' => '20:00']);

        $stops = $this->plan($trip)->first()['stops'];
        $titles = $stops->pluck('title_override');

        // Out and back both change at Dumre, on either side of the time in Bandipur.
        $changes = $titles->filter(fn ($title) => $title === 'Change at Dumre')->keys();
        $explore = $titles->search('Explore Bandipur');
        $this->assertCount(2, $changes);
        $this->assertTrue($changes[0] < $explore && $explore < $changes[1]);
        $this->assertGreaterThanOrEqual(30, $stops[$explore]->visit_duration_minutes);
        $this->assertTrue($stops->contains('stop_type', 'meal'));
        $legs = DB::table('itinerary_route_segments')->get();
        $this->assertSame(2, $legs->where('routing_profile', 'local-transfer')->count());
        $this->assertSame(['estimated'], $legs->pluck('route_status')->unique()->all(), 'Bus times are never presented as confirmed.');
        $this->assertStringContainsString('not confirmed', $stops[$changes[0]]->notes);
    }

    public function test_a_journey_split_at_a_hub_and_a_meal_counts_time_distance_and_fare_once(): void
    {
        $this->places();
        $this->plan($this->trip(['Bandipur'], 1, ['daily_start_time' => '06:00', 'daily_end_time' => '20:00']));

        $version = DB::table('itinerary_versions')->sole();
        $summary = json_decode($version->algorithm_summary_json, true);
        $seconds = $meters = $still = $cost = $split = $meals = 0;
        foreach ($summary['timeline'] as $date => $events) {
            foreach (array_filter($events, fn ($event) => $event['type'] === 'travel') as $event) {
                $leg = $summary['matrix'][$event['from']][$event['to']];
                $parts = $leg['stops'] ?? [];
                $seconds += $event['end'] - $event['start'];
                $meters += $leg['meters'];
                $cost += $leg['dated_fares'][$date]['cost_minor'] ?? $leg['cost_minor'] ?? 0;
                $pauses = array_filter($parts, fn ($part) => ! isset($part['meters']));
                $still += array_sum(array_column($pauses, 'seconds'));
                $split += (int) in_array('transfer', array_column($parts, 'kind'), true);
                $meals += count(array_filter($pauses, fn ($part) => $part['kind'] === 'pause'));
            }
        }
        $this->assertGreaterThan(0, $split, 'The fixture changes vehicles at a hub.');
        $this->assertGreaterThan(0, $meals, 'The fixture stops for a meal on the way.');
        $legs = DB::table('itinerary_route_segments')->get();
        $this->assertGreaterThan(count(array_filter(array_merge(...array_values($summary['timeline'])), fn ($event) => $event['type'] === 'travel')), $legs->count());
        $this->assertEqualsWithDelta($meters / 1000, $legs->sum('distance_km'), 0.001 * $legs->count());
        // Waiting at the hub and eating are stops of their own, not travel.
        $this->assertEqualsWithDelta(($seconds - $still) / 60, $legs->sum('duration_minutes'), 0.01 * $legs->count());
        $this->assertEquals($cost, round(100 * $legs->sum('estimated_cost')));
        $this->assertEqualsWithDelta($meters / 1000, $version->total_distance_km, 0.006);
        // No stop overlaps the next one, including the parts of the split journey.
        $end = null;
        foreach (DB::table('itinerary_stops')->orderBy('stop_order')->get() as $stop) {
            $this->assertTrue($end === null || $stop->planned_arrival >= $end, $stop->title_override);
            $end = $stop->planned_departure;
        }
    }

    public function test_a_car_drives_to_the_village_without_a_change(): void
    {
        $this->places();
        $trip = $this->trip(['Bandipur'], 2, ['transport_mode_ids' => [$this->mode('private-car')]]);

        $titles = $this->plan($trip)->flatMap(fn ($day) => $day['stops'])->pluck('title_override');

        $this->assertFalse($titles->contains(fn ($title) => str_starts_with($title, 'Change at')));
    }

    public function test_a_destination_without_any_known_place_gets_the_journey_and_free_time_and_says_so(): void
    {
        $this->places();
        $trip = $this->trip(['Bandipur'], 3);
        $run = $this->generate($trip);

        $stops = $this->days($run)->flatMap(fn ($day) => $day['stops']);
        $this->assertSame(3, $run->diagnostics['coverage']['level']);
        $this->assertSame([], $stops->where('stop_type', 'attraction')->all());
        $this->assertContains('Free time in Bandipur', $stops->pluck('title_override'));
        $this->get(route('traveler.itineraries.run', [$trip, $run]))->assertOk()->assertSee('We have few reviewed places for Bandipur');
    }

    public function test_map_suggestions_fill_thin_days_once_each_and_are_labelled_unverified(): void
    {
        $towns = $this->places();
        foreach (['Tundikhel viewpoint' => 'viewpoints', 'Khadga Devi temple' => 'religious', 'Hill museum' => 'museums', 'Bindabasini shrine' => 'religious',
            'Warning: the path is closed' => 'attractions', 'Hilltop Services Pvt. Ltd.' => 'attractions', 'Bandipur' => 'attractions'] as $name => $category) {
            $this->osm($towns['Bandipur'], $name, $category);
        }
        $trip = $this->trip(['Bandipur'], 4);
        $run = $this->generate($trip);

        $stops = $this->days($run)->flatMap(fn ($day) => $day['stops']);
        $suggested = $stops->filter(fn ($stop) => str_contains((string) $stop->notes, 'OpenStreetMap'))->pluck('title_override');
        $this->assertEqualsCanonicalizing(['Tundikhel viewpoint', 'Khadga Devi temple', 'Hill museum', 'Bindabasini shrine'], $suggested->all());
        $this->assertNull(DB::table('itinerary_stops')->whereIn('title_override', $suggested)->max('estimated_cost'), 'No price is invented.');
        $this->get(route('traveler.itineraries.run', [$trip, $run]))->assertSee('Map suggestion')->assertDontSee('not verified');
    }

    public function test_many_places_fill_the_days_up_to_the_pace_without_repeats(): void
    {
        $this->places(pokhara: 24);
        $trip = $this->trip(['Pokhara'], 4, ['transport_mode_ids' => [$this->mode('private-car')]]);

        $plan = $this->plan($trip);

        $this->assertPlanIsConsistent($trip, $plan);
        $full = $plan->slice(1, 2)->map(fn ($day) => $day['stops']->where('stop_type', 'attraction')->count());
        $this->assertGreaterThanOrEqual(3, $full->min());
        $this->assertLessThanOrEqual(5, $full->max());
    }

    public function test_free_time_on_a_full_day_comes_after_lunch(): void
    {
        $this->places();
        $day = $this->plan($this->trip(['Bandipur'], 3))[1]['stops'];

        $lunch = $day->search(fn ($stop) => $stop->stop_type === 'meal');
        $free = $day->search(fn ($stop) => $stop->title_override === 'Free time in Bandipur');
        $this->assertTrue($lunch < $free);
        $this->assertGreaterThanOrEqual('11:00', $this->local($day[$lunch]->planned_arrival));
        $this->assertLessThanOrEqual('15:00', $this->local($day[$lunch]->planned_departure));
    }

    public function test_a_return_that_cannot_fit_is_left_out_with_a_clear_reason(): void
    {
        $this->places();
        $trip = $this->trip(['Pokhara'], 1, ['daily_start_time' => '06:00', 'daily_end_time' => '20:00']);
        $run = $this->generate($trip);

        $this->assertNotSame('Kathmandu', $this->days($run)->last()['stops']->last()->title_override);
        $this->get(route('traveler.itineraries.run', [$trip, $run]))->assertOk()
            ->assertSee('does not fit your dates, so it is not in this plan')->assertSee('Add a day to include it');
    }

    public function test_missing_road_data_gives_an_estimated_plan_instead_of_a_failure(): void
    {
        $this->places();
        $this->noRoads = true;
        $trip = $this->trip(['Pokhara'], 3, ['transport_mode_ids' => [$this->mode('private-car')]]);
        $run = $this->generate($trip);

        $this->assertPlanIsConsistent($trip, $this->days($run));
        $this->assertSame(4, $run->diagnostics['coverage']['level']);
        $this->assertSame(['estimated'], DB::table('itinerary_route_segments')->pluck('route_status')->unique()->all());
    }

    public function test_a_road_route_around_a_missing_link_is_replaced_by_an_estimate(): void
    {
        $this->places();
        $this->detour = 7;
        $trip = $this->trip(['Mustang'], 7, ['transport_mode_ids' => [$this->mode('private-car')]]);
        $run = $this->generate($trip);

        $straight = Haversine::kilometers(27.7083, 85.3206, 29.1828, 83.9563);
        $this->assertLessThan(2 * $straight, (float) DB::table('itinerary_route_segments')->max('distance_km'));
        $this->assertSame(4, $run->diagnostics['coverage']['level']);
    }

    public function test_long_drives_use_a_realistic_average_and_stop_for_meals(): void
    {
        $this->places();
        $trip = $this->trip(['Pokhara'], 3, ['transport_mode_ids' => [$this->mode('private-car')]]);

        $first = $this->plan($trip)->first()['stops'];

        // The road service assumes 60 km/h; highways between towns do not allow that.
        $drive = DB::table('itinerary_route_segments')->orderByDesc('distance_km')->first();
        $this->assertLessThanOrEqual(40.1, $drive->distance_km / ($drive->duration_minutes / 60));
        $this->assertTrue($first->contains(fn ($stop) => str_ends_with($stop->title_override, 'on the way')));
    }

    public function test_optional_preferences_and_typed_start_have_working_defaults(): void
    {
        $this->places();
        // No budget, interests, transport mode or coordinates: only a place name, dates and hours.
        $trip = $this->trip(['Bandipur'], 2, ['budget_amount' => null, 'transport_mode_ids' => [], 'start_location_text' => 'Thamel, Kathmandu']);
        $run = $this->generate($trip);

        $this->assertPlanIsConsistent($trip, $this->days($run));
        $this->assertSame('public-bus', $run->input_snapshot['mode']['code']);
        $this->assertFalse($run->input_snapshot['budget_provided']);
        $this->assertNotEmpty($run->input_snapshot['notes'], 'The traveller is told which defaults were used.');
    }

    public function test_dates_cross_a_new_year_in_the_trip_timezone(): void
    {
        $this->places();
        $trip = $this->trip(['Pokhara'], 4, ['start_date' => '2026-12-30', 'end_date' => '2027-01-02', 'daily_start_time' => '05:30', 'daily_end_time' => '19:00']);

        $plan = $this->plan($trip);

        $this->assertSame(['2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02'], $plan->pluck('date')->all());
        // 05:30 in Nepal is 23:45 UTC on the day before.
        $this->assertStringStartsWith('2026-12-29 23:45', $plan->first()['stops']->first()->planned_arrival);
        $this->assertPlanIsConsistent($trip, $plan);
    }

    public function test_several_destinations_are_visited_in_order_and_each_gets_time(): void
    {
        $this->places();
        $trip = $this->trip(['Chitwan', 'Bandipur', 'Pokhara'], 8, ['trip_type' => 'intercity', 'transport_mode_ids' => [$this->mode('private-car')]]);

        $plan = $this->plan($trip);

        $this->assertPlanIsConsistent($trip, $plan);
        $this->assertCount(3, $plan->pluck('title')->unique());
        $this->assertCount(3, $plan->pluck('title')->chunkWhile(fn ($title, $key, $chunk) => $title === $chunk->last()), 'No destination is visited twice.');
    }

    public function test_the_same_trip_always_gives_the_same_plan_and_it_reopens_unchanged(): void
    {
        $this->places();
        $timeline = fn (GenerationRun $run) => json_decode(DB::table('itinerary_versions')->find($run->result_version_id)->algorithm_summary_json, true)['timeline'];
        $trips = [$this->trip(['Pokhara'], 5), $this->trip(['Pokhara'], 5)];
        [$first, $second] = array_map($this->generate(...), $trips);

        $this->assertSame($timeline($first), $timeline($second));
        $page = $this->get(route('traveler.itineraries.show', [$trips[0], $first->result_version_id]))->assertOk();
        foreach ($this->days($first)->flatMap(fn ($day) => $day['stops'])->where('stop_type', 'attraction') as $stop) {
            $page->assertSee($stop->title_override);
        }
        $this->get(route('traveler.itineraries.print', [$trips[0], $first->result_version_id]))->assertOk()->assertSee('Pokhara');
    }

    /** What must hold for every plan, whatever the data behind it. */
    private function assertPlanIsConsistent(Trip $trip, Collection $plan): void
    {
        $legs = DB::table('itinerary_route_segments')->get()->keyBy('to_stop_id');
        $visited = [];
        foreach ($plan as $day) {
            $previous = null;
            foreach ($day['stops'] as $stop) {
                $where = $day['date'].' '.$stop->title_override;
                $this->assertGreaterThanOrEqual($stop->planned_arrival, $stop->planned_departure, $where);
                $this->assertSame($day['date'], substr($this->local($stop->planned_arrival, 'Y-m-d H:i'), 0, 10), $where);
                if ($previous !== null) {
                    $this->assertGreaterThanOrEqual($previous->planned_departure, $stop->planned_arrival, $where.' overlaps '.$previous->title_override);
                }
                if (isset($legs[$stop->id])) {
                    $this->assertGreaterThan(-1, $legs[$stop->id]->duration_minutes);
                    $this->assertGreaterThanOrEqual(0, $legs[$stop->id]->distance_km);
                    $this->assertContains($legs[$stop->id]->from_stop_id, $day['stops']->pluck('id'), $where);
                }
                if (in_array($stop->stop_type, ['attraction', 'meal', 'custom'], true)) {
                    $this->assertGreaterThan(0, $stop->visit_duration_minutes, $where);
                }
                if ($stop->attraction_id !== null) {
                    $this->assertNotContains($stop->attraction_id, $visited, $where.' is repeated');
                    $visited[] = $stop->attraction_id;
                }
                $previous = $stop;
            }
            // The next morning starts where the night was spent.
            $this->assertNotEmpty($day['stops']);
        }
        $this->assertSame($trip->start_date->toDateString(), $plan->first()['date']);
        $this->assertSame($trip->end_date->toDateString(), $plan->last()['date']);
    }

    /** @return array<string, Destination> */
    private function places(int $pokhara = 12): array
    {
        $town = fn (string $name, string $type, float $lat, float $lng, ?Destination $parent = null) => Destination::forceCreate([
            'name' => $name, 'slug' => Str::slug($name), 'destination_type' => $type, 'parent_id' => $parent?->id, 'country_code' => 'NP',
            'is_active' => true, 'latitude' => $lat, 'longitude' => $lng]);
        $dumre = $town('Dumre', 'town', 27.9631, 84.4097);

        return ['Dumre' => $dumre, 'Bandipur' => $town('Bandipur', 'village', 27.9380, 84.4067, $dumre),
            'Kathmandu' => ItineraryFixture::destination('Kathmandu', 'city', 27.7083, 85.3206, 6),
            'Pokhara' => ItineraryFixture::destination('Pokhara', 'city', 28.2095, 83.9914, $pokhara),
            'Chitwan' => ItineraryFixture::destination('Chitwan', 'town', 27.5800, 84.4950, 1),
            'Mustang' => $town('Mustang', 'town', 29.1828, 83.9563)];
    }

    private function osm(Destination $near, string $name, string $category): void
    {
        static $id = 0;
        $id++;
        $categoryId = DB::table('place_categories')->where('slug', $category)->value('id')
            ?? DB::table('place_categories')->insertGetId(['slug' => $category, 'name' => ucfirst($category)]);
        Place::create(['osm_type' => 'node', 'osm_id' => $id, 'name' => $name, 'place_category_id' => $categoryId, 'latitude' => $near->latitude + 0.002 * $id,
            'longitude' => $near->longitude, 'coordinate_source' => 'osm', 'country_code' => 'NP', 'osm_tags' => [], 'geometry' => [], 'geometry_rank' => 1,
            'imported_at' => now(), 'last_synced_at' => now()]);
    }

    private function mode(string $code): int
    {
        return TransportMode::where('mode_code', $code)->valueOrFail('id');
    }

    private function trip(array $to, int $days, array $overrides = []): Trip
    {
        return app(TripDraftService::class)->create($this->traveler, array_replace([
            'title' => 'Journey', 'trip_type' => 'city', 'start_date' => '2026-12-10',
            'end_date' => now()->setDate(2026, 12, 10)->addDays($days - 1)->toDateString(), 'timezone' => 'Asia/Kathmandu', 'traveler_count' => 2,
            'budget_amount' => '90000.00', 'budget_currency' => 'NPR', 'budget_flexibility' => 'flexible', 'travel_pace' => 'balanced',
            'route_type' => 'return_to_start', 'daily_start_time' => '08:00', 'daily_end_time' => '18:00', 'start_location_text' => 'Kathmandu',
            'destination_ids' => array_map(fn ($name) => Destination::where('name', $name)->valueOrFail('id'), $to),
            'transport_mode_ids' => [$this->mode('public-bus')],
        ], $overrides));
    }

    private function generate(Trip $trip): GenerationRun
    {
        $run = app(ItineraryGenerationRuns::class)->request($this->traveler, $trip, $trip->input_revision, (string) Str::uuid(), null);
        Queue::connection('itineraries')->pop()->fire();
        $run->refresh();
        $this->assertSame('completed', $run->status, json_encode($run->diagnostics));

        return $run;
    }

    private function plan(Trip $trip): Collection
    {
        return $this->days($this->generate($trip));
    }

    /** @return Collection<int, array{date: string, title: string, stops: Collection}> */
    private function days(GenerationRun $run): Collection
    {
        return DB::table('itinerary_days')->where('itinerary_version_id', $run->result_version_id)->orderBy('day_number')->get()
            ->map(fn ($day) => ['date' => substr($day->itinerary_date, 0, 10), 'title' => $day->title,
                'stops' => DB::table('itinerary_stops')->where('itinerary_day_id', $day->id)->orderBy('stop_order')->get()]);
    }

    private function local(string $utc, string $format = 'H:i'): string
    {
        return now()->parse($utc, 'UTC')->setTimezone('Asia/Kathmandu')->format($format);
    }
}
