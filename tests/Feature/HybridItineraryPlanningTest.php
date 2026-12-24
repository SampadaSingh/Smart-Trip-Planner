<?php

namespace Tests\Feature;

use App\Jobs\GenerateItinerary;
use App\Models\Attraction;
use App\Models\Destination;
use App\Models\GenerationRun;
use App\Models\InterestTag;
use App\Models\TransportRate;
use App\Models\TravelPackage;
use App\Models\Trip;
use App\Models\User;
use App\Services\Planning\AttractionRanker;
use App\Services\Planning\ItineraryGenerationRuns;
use App\Services\Planning\PackageItineraryEvidence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

/** Phase 1: ranking by preference, segments, transfer days, repair, unpriced legs and queue behaviour. */
class HybridItineraryPlanningTest extends TestCase
{
    use RefreshDatabase;

    private array $catalog;

    private User $traveler;

    /** @var list<int> Points in each routing request. */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(6, 0));
        config(['geographic.providers.osrm.url' => 'https://itinerary.example',
            'geographic.providers.osrm.interval' => 0, 'geographic.retries' => 0]);
        Cache::flush();
        Sleep::fake(syncWithCarbon: true);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        // Roads at 40 km/h over the straight line, so distances between towns are realistic.
        Http::fake(['https://itinerary.example/table/v1/driving/*' => function (Request $request) {
            $points = array_map(fn ($pair) => array_map(floatval(...), explode(',', $pair)),
                explode(';', urldecode(basename(parse_url($request->url(), PHP_URL_PATH)))));
            $this->requests[] = count($points);
            $meters = array_map(fn ($a) => array_map(fn ($b) => round(111_000 * hypot($a[1] - $b[1], ($a[0] - $b[0]) * 0.885)), $points), $points);

            return Http::response(['code' => 'Ok', 'distances' => $meters,
                'durations' => array_map(fn ($row) => array_map(fn ($value) => round($value * 3.6 / 40), $row), $meters)]);
        }]);
        $this->catalog = ItineraryFixture::catalog();
        $this->traveler = ItineraryFixture::traveler();
    }

    private function city(string $name = 'Kathmandu', int $places = 12, ?InterestTag $tag = null, float $lat = 27.70, float $lng = 85.32): Destination
    {
        return ItineraryFixture::destination($name, 'city', $lat, $lng, $places, $tag);
    }

    /** @param  list<Destination>  $destinations */
    private function trip(array $destinations, string $start, string $end, array $overrides = [], array $mustVisit = []): Trip
    {
        $this->actingAs($this->traveler)->post(route('traveler.trips.store'), ItineraryFixture::draft($this->catalog, array_replace([
            'trip_type' => count($destinations) > 1 ? 'intercity' : 'city', 'start_date' => $start, 'end_date' => $end,
            'destination_ids' => array_map(fn ($destination) => $destination->id, $destinations),
            'budget_amount' => '90000.00', 'daily_start_time' => '08:00', 'daily_end_time' => '18:00',
            'start_latitude' => (string) $destinations[0]->latitude, 'start_longitude' => (string) $destinations[0]->longitude,
        ], $overrides)))->assertRedirect()->assertSessionHasNoErrors();
        $trip = Trip::latest('id')->firstOrFail();
        if ($mustVisit) {
            $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => $trip->input_revision, 'stops' => array_map(
                fn (Attraction $place) => ['attraction_id' => $place->id, 'preference_type' => 'must_visit', 'is_selected' => true], $mustVisit)])->assertOk();
        }

        return $trip->refresh();
    }

    private function submit(Trip $trip): GenerationRun
    {
        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision,
            'idempotency_key' => (string) Str::uuid(), 'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id')])
            ->assertRedirect()->assertSessionHasNoErrors();

        return GenerationRun::where('trip_id', $trip->id)->latest('id')->firstOrFail();
    }

    private function generate(Trip $trip): GenerationRun
    {
        $run = $this->submit($trip);
        Queue::connection('itineraries')->pop()->fire();
        $run->refresh();
        $this->assertSame('completed', $run->status, json_encode($run->diagnostics['reasons'] ?? $run->diagnostics));

        return $run;
    }

    private function days(GenerationRun $run): array
    {
        return DB::table('itinerary_days')->where('itinerary_version_id', $run->result_version_id)->orderBy('day_number')->get()->all();
    }

    /** @return array<int, list<int>> attraction IDs per day number, empty days included */
    private function visits(GenerationRun $run): array
    {
        $visits = [];
        foreach ($this->days($run) as $day) {
            $visits[$day->day_number] = DB::table('itinerary_stops')->where('itinerary_day_id', $day->id)->where('stop_type', 'attraction')
                ->orderBy('stop_order')->pluck('attraction_id')->all();
        }

        return $visits;
    }

    private function summary(GenerationRun $run): array
    {
        return json_decode(DB::table('itinerary_versions')->where('id', $run->result_version_id)->value('algorithm_summary_json'), true);
    }

    private function place(string $name): Attraction
    {
        return Attraction::where('name', $name.' (synthetic)')->firstOrFail();
    }

    public function test_short_intercity_trip_uses_travel_days_and_covers_both_cities(): void
    {
        $kathmandu = $this->city();
        $pokhara = $this->city('Pokhara', 12, null, 28.21, 83.96);

        $run = $this->generate($this->trip([$kathmandu, $pokhara], '2026-12-10', '2026-12-13'));

        $days = $this->days($run);
        $visits = $this->visits($run);
        $this->assertSame(['mixed', 'mixed', 'travel', 'travel'], array_column($days, 'day_type'));
        $this->assertStringContainsString('Kathmandu → Pokhara', $days[2]->notes);
        $this->assertStringContainsString('Pokhara → ', $days[3]->notes);
        $this->assertLessThanOrEqual(1, count($visits[3]), 'A travel day stays light.');
        $destinations = Attraction::whereIn('id', array_merge(...$visits))->pluck('destination_id')->unique()->all();
        $this->assertEqualsCanonicalizing([$kathmandu->id, $pokhara->id], $destinations);
        $this->assertCount(1, $this->requests, 'A short trip still needs only one matrix.');
        $this->get(route('traveler.itineraries.run', [$run->trip_id, $run]))->assertOk()->assertSee('Travel day: Kathmandu → Pokhara');
    }

    public function test_long_city_trip_is_split_into_segments_without_an_oversized_matrix(): void
    {
        config(['geographic.max_matrix_points' => 20]);
        $city = $this->city(places: 45);

        $run = $this->generate($this->trip([$city], '2026-12-05', '2026-12-24'));

        $visits = $this->visits($run);
        $all = array_merge(...$visits);
        $this->assertCount(20, $visits);
        $this->assertCount(20, array_filter($visits), 'Every day has something to do.');
        $this->assertSame(count($all), count(array_unique($all)), 'Segments never repeat a place.');
        $this->assertLessThanOrEqual(1, max(array_map(count(...), $visits)) - min(array_map(count(...), $visits)), 'Days are evenly filled.');
        $this->assertGreaterThan(2, count($this->requests));
        $this->assertLessThanOrEqual(20, max($this->requests));
        $this->assertCount(3, $run->diagnostics['segments']);
        $this->assertSame('feasible', $this->summary($run)['validation']['status']);
    }

    public function test_long_intercity_trip_combines_segments_into_one_valid_itinerary_that_can_be_edited(): void
    {
        config(['geographic.max_matrix_points' => 20]);
        $kathmandu = $this->city(places: 40);
        $pokhara = $this->city('Pokhara', 20, null, 28.21, 83.96);
        $tansen = $this->city('Tansen', 6, null, 27.87, 83.55);

        $run = $this->generate($this->trip([$kathmandu, $pokhara, $tansen], '2026-12-05', '2026-12-28'));

        $summary = $this->summary($run);
        $this->assertCount(24, $summary['timeline']);
        $this->assertSame('feasible', $summary['validation']['status']);
        $dates = array_keys($summary['days']);
        foreach (array_slice($dates, 1) as $index => $date) {
            $this->assertSame($summary['days'][$dates[$index]]['endpoint'], $summary['days'][$date]['origin'], 'Each day starts where the last one ended.');
        }
        $types = array_count_values(array_column($this->days($run), 'day_type'));
        $this->assertGreaterThanOrEqual(2, $types['travel']);
        $this->assertLessThanOrEqual(20, max($this->requests));
        $shares = array_count_values(array_column($summary['days'], 'destination'));
        $this->assertGreaterThan($shares['region-'.$tansen->id], $shares['region-'.$kathmandu->id], 'More places earn more days.');

        // Editing revalidates the long plan in the same small matrices.
        $this->requests = [];
        $orders = array_map(fn ($events) => array_values(array_column(array_filter($events, fn ($event) => $event['type'] === 'visit'), 'id')), $summary['timeline']);
        $removed = array_shift($orders[$dates[0]]);
        $response = $this->postJson(route('traveler.itineraries.edit', [$run->trip_id, $run->result_version_id]), [
            'input_revision' => 1, 'generation_head' => $run->id, 'orders' => $orders, 'removed' => [$removed]])->assertOk();
        $this->assertNotSame($run->result_version_id, $response->json('version_id'));
        $this->assertLessThanOrEqual(20, max($this->requests ?: [0]));
    }

    public function test_trips_beyond_the_configured_limit_are_rejected_with_the_limit(): void
    {
        config(['planner.max_days' => 21]);
        $trip = $this->trip([$this->city()], '2026-12-05', '2026-12-26');

        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => 1, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors(['generation' => 'Generation supports up to 21 calendar days.']);
        $this->get(route('traveler.trips.show', $trip))->assertSee('Shorten the trip to 21 calendar days');
    }

    public function test_a_journey_longer_than_a_day_is_spread_over_travel_days_with_one_fare(): void
    {
        $kathmandu = $this->city();
        $far = $this->city('Farwest', 6, null, 28.95, 76.9);

        $run = $this->generate($this->trip([$kathmandu, $far], '2026-12-05', '2026-12-14', ['route_type' => 'open']));

        $summary = $this->summary($run);
        $parts = array_filter(array_column($summary['days'], 'via'));
        $this->assertCount(2, $parts);
        $parts = array_values($parts);
        $this->assertSame([1, 2], array_column($parts, 'part'));
        $legs = DB::table('itinerary_route_segments')->where('itinerary_version_id', $run->result_version_id)
            ->where('duration_minutes', '>', 400)->orderBy('id')->get();
        $this->assertCount(2, $legs);
        $this->assertGreaterThan(0, $legs[0]->estimated_cost);
        $this->assertEquals(0, $legs[1]->estimated_cost);
        $this->assertStringContainsString('counted on the first day', $legs[1]->notes);
    }

    public function test_a_same_day_return_that_cannot_fit_keeps_the_visit_and_explains_the_missing_journey(): void
    {
        $kathmandu = $this->city();
        $far = $this->city('Dharan', 5, null, 26.81, 87.28);

        $run = $this->generate($this->trip([$far], '2026-12-10', '2026-12-10', [
            'start_latitude' => (string) $kathmandu->latitude, 'start_longitude' => '83.90']));

        $this->assertNotEmpty($this->visits($run)[1]);
        $this->assertStringContainsString('does not fit your dates', implode(' ', $run->diagnostics['assumptions']));
    }

    public function test_must_visit_places_displace_optional_ones_and_an_impossible_one_gets_an_exact_reason(): void
    {
        $city = $this->city(places: 12);
        $last = $this->place('Kathmandu sight 12');
        $closed = $this->place('Kathmandu sight 11');
        $closed->weeklyHours()->update(['is_closed' => true, 'opens_at' => null, 'closes_at' => null]);
        $last->update(['quality_score' => 1]);

        $run = $this->generate($this->trip([$city], '2026-12-10', '2026-12-10', ['travel_pace' => 'relaxed'], [$last, $closed]));

        $visits = $this->visits($run)[1];
        $this->assertContains($last->id, $visits);
        $this->assertNotContains($closed->id, $visits);
        $this->assertCount(3, $visits, 'The rest of the day is still planned.');
        $missed = collect($run->diagnostics['omissions'])->firstWhere('visit', 'place-'.$closed->id);
        $this->assertTrue($missed['must_visit']);
        $this->assertSame('opening_window', $missed['code']);
        $this->get(route('traveler.itineraries.run', [$run->trip_id, $run]))->assertSee('Must-visit places that did not fit')
            ->assertSee('Kathmandu sight 11 (synthetic) — The visit did not fit a reviewed opening interval.');
    }

    public function test_a_must_visit_place_far_from_the_centre_removes_only_as_many_optional_visits_as_needed(): void
    {
        $city = $this->city(places: 8);
        $remote = $this->place('Kathmandu sight 8');
        $remote->update(['latitude' => 27.75, 'longitude' => 84.05, 'quality_score' => 1]);

        $run = $this->generate($this->trip([$city], '2026-12-10', '2026-12-10', [], [$remote]));

        $visits = $this->visits($run)[1];
        $this->assertContains($remote->id, $visits);
        $this->assertGreaterThan(1, count($visits));
        $this->assertLessThan(5, count($visits), 'The pace limit is a maximum, not a target.');
    }

    public function test_an_overfull_day_drops_low_ranked_places_and_moves_others_instead_of_failing(): void
    {
        $city = $this->city(places: 10);
        Attraction::where('destination_id', $city->id)->update(['estimated_visit_minutes' => 180]);

        $run = $this->generate($this->trip([$city], '2026-12-10', '2026-12-12', ['travel_pace' => 'packed']));

        $visits = $this->visits($run);
        foreach ($visits as $day) {
            $this->assertGreaterThanOrEqual(2, count($day));
            $this->assertLessThanOrEqual(3, count($day), 'Three-hour visits limit the day, although a packed pace allows eight.');
        }
        $placed = array_merge(...$visits);
        $this->assertContains($this->place('Kathmandu sight 1')->id, $placed);
        $omitted = array_column($run->diagnostics['omissions'], 'visit');
        $this->assertContains('place-'.$this->place('Kathmandu sight 10')->id, $omitted);
        $this->assertCount(10, array_unique([...$omitted, ...array_map(fn ($id) => 'place-'.$id, $placed)]), 'Every candidate is placed or explained.');
    }

    public function test_a_chosen_place_that_is_closed_is_replaced_by_one_nearby(): void
    {
        $city = $this->city(places: 6);
        $closed = $this->place('Kathmandu sight 2');
        $closed->weeklyHours()->update(['is_closed' => true, 'opens_at' => null, 'closes_at' => null]);
        $trip = $this->trip([$city], '2026-12-10', '2026-12-10', ['travel_pace' => 'relaxed']);
        $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => 1, 'stops' => [
            ['attraction_id' => $closed->id, 'preference_type' => 'preferred', 'is_selected' => true]]])->assertOk();

        $run = $this->generate($trip->refresh());

        $this->assertCount(3, $this->visits($run)[1]);
        $this->assertStringContainsString('Nearby alternative to Kathmandu sight 2', implode(' ', $this->summary($run)['stop_reasons']));
    }

    public function test_matching_places_come_first_and_every_stop_says_why(): void
    {
        $culture = InterestTag::create(['name' => 'Culture and Heritage', 'slug' => 'fixture-culture-heritage', 'is_active' => true]);
        $city = $this->city(places: 10);
        // The matching places have the lowest quality scores, so only the preference can put them first.
        foreach ([9, 10] as $number) {
            $this->place("Kathmandu sight {$number}")->tags()->attach($culture->id, ['weight' => '0.9000']);
        }

        $run = $this->generate($this->trip([$city], '2026-12-10', '2026-12-10', ['interests' => [['tag_id' => $culture->id, 'weight' => '1']]]));

        $visits = $this->visits($run)[1];
        $reasons = $this->summary($run)['stop_reasons'];
        $this->assertCount(5, $visits);
        foreach ([9, 10] as $number) {
            $id = $this->place("Kathmandu sight {$number}")->id;
            $this->assertContains($id, $visits);
            $this->assertSame('Matches: Culture and Heritage', $reasons['place-'.$id]);
        }
        $this->assertCount(5, $reasons);
        $this->assertContains('Fills free time in Kathmandu', $reasons);
        $this->get(route('traveler.itineraries.run', [$run->trip_id, $run]))->assertDontSee('Why this stop');
    }

    public function test_the_order_alternates_between_selected_interests(): void
    {
        $place = fn (int $id, array $interests, int $quality) => ['id' => $id, 'issues' => [], 'destination' => 'region-1', 'priority' => 'preferred',
            'chosen' => false, 'quality' => $quality, 'cost_minor' => 0, 'environment' => null, 'interests' => $interests];
        // Four strong culture places would fill the day before the one lake if only the score counted.
        $places = ['place-1' => $place(1, ['tag-1' => 1.0], 95), 'place-2' => $place(2, ['tag-1' => 1.0], 94), 'place-3' => $place(3, ['tag-1' => 1.0], 93),
            'place-4' => $place(4, ['tag-1' => 1.0], 92), 'place-5' => $place(5, ['tag-2' => 1.0], 10), 'place-6' => $place(6, [], 99)];

        $ranked = array_column(app(AttractionRanker::class)->rank($places, ['interests' => ['tag-1' => 1.0, 'tag-2' => 0.8], 'budget_minor' => 1000])['ranked'], 'id');

        $this->assertSame(['place-1', 'place-5'], array_slice($ranked, 0, 2));
        $this->assertSame('place-6', $ranked[5], 'A place without a matching interest only fills what is left.');
    }

    public function test_package_evidence_only_nudges_the_ranking_and_never_adds_text_or_unknown_places(): void
    {
        $city = $this->city(places: 9);
        $package = $this->package('Six days in the valley', [
            ['Kathmandu sight 9 (synthetic) and an unknown palace', 'SCRAPED TEXT THAT MUST NOT BE COPIED about Kathmandu sight 7 (synthetic)', 'Kathmandu', 'Hotel in Kathmandu'],
        ]);
        $ids = Attraction::where('destination_id', $city->id)->pluck('id')->all();
        $destinations = ['region-'.$city->id => ['label' => 'Kathmandu']];
        $evidence = app(PackageItineraryEvidence::class)->forTrip($destinations, 1, $ids);
        $this->assertEqualsCanonicalizing([$this->place('Kathmandu sight 9')->id, $this->place('Kathmandu sight 7')->id], array_keys($evidence['places']));
        $this->assertSame('Hotel', $evidence['stays']['region-'.$city->id]['kind']);

        $trip = $this->trip([$city], '2026-12-10', '2026-12-10', ['travel_pace' => 'relaxed']);
        $run = $this->generate($trip);

        $this->assertStringNotContainsString('SCRAPED TEXT', json_encode([$run->input_snapshot, $run->diagnostics, $this->summary($run)]));
        $this->assertStringContainsString('Recommended from similar itineraries', implode(' ', $this->summary($run)['stop_reasons']));
        $this->get(route('traveler.itineraries.run', [$trip, $run]))->assertSee('Where to stay')->assertSee('most often a hotel');

        // Unpublished packages count for nothing, and planning works without any evidence.
        $package->forceFill(['is_published' => false])->save();
        $this->assertSame([], app(PackageItineraryEvidence::class)->forTrip($destinations, 1, $ids)['places']);
        $this->assertCount(3, $this->visits($this->generate($this->trip([$city], '2026-12-11', '2026-12-11', ['travel_pace' => 'relaxed'])))[1]);
    }

    public function test_places_already_visited_give_way_to_new_ones(): void
    {
        $city = $this->city(places: 5);
        $first = $this->generate($this->trip([$city], '2026-12-10', '2026-12-10', ['travel_pace' => 'relaxed']));
        $seen = $this->visits($first)[1];
        DB::table('itinerary_versions')->where('id', $first->result_version_id)->update(['status' => 'active']);
        DB::table('itinerary_stops')->whereIn('attraction_id', $seen)->update(['status' => 'completed']);

        $second = $this->generate($this->trip([$city], '2026-12-20', '2026-12-20', ['travel_pace' => 'relaxed']));

        $this->assertEqualsCanonicalizing($seen, $second->input_snapshot['history']['visited']);
        $this->assertCount(2, array_diff($this->visits($second)[1], $seen), 'Both unseen places are used before a repeat.');
    }

    public function test_missing_and_foreign_currency_fares_are_kept_as_not_priced(): void
    {
        $city = $this->city();
        TransportRate::query()->update(['currency' => 'USD']);

        $run = $this->generate($this->trip([$city], '2026-12-10', '2026-12-10'));

        $legs = DB::table('itinerary_route_segments')->where('itinerary_version_id', $run->result_version_id)->get();
        $this->assertNotEmpty($legs);
        $this->assertCount(0, $legs->whereNotNull('estimated_cost'));
        $this->assertSame(0, DB::table('expense_estimates')->where('itinerary_version_id', $run->result_version_id)->where('category', 'local_transport')->count());
        $page = $this->get(route('traveler.itineraries.run', [$run->trip_id, $run]))->assertOk()
            ->assertSee('Not priced')->assertSee('not in this total');
        $this->assertStringNotContainsString('route evidence', $page->getContent());
        $this->get(route('traveler.itineraries.print', [$run->trip_id, $run->result_version_id]))->assertSee('Not priced');
    }

    public function test_a_queued_run_is_processed_by_the_itineraries_worker_only(): void
    {
        $run = $this->submit($this->trip([$this->city()], '2026-12-10', '2026-12-11'));
        $this->assertDatabaseHas('jobs', ['queue' => 'itineraries']);

        Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0]);
        $this->assertSame('queued', $run->fresh()->status);
        Artisan::call('queue:work', ['connection' => 'itineraries', '--once' => true, '--sleep' => 0]);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_queue_limits_are_ordered_and_the_dev_worker_matches_them(): void
    {
        $limits = config('planner.queue');
        $this->assertLessThan($limits['lease'], $limits['timeout']);
        $this->assertLessThan(config('queue.connections.itineraries.retry_after'), $limits['lease']);
        $dev = implode(' ', json_decode(file_get_contents(base_path('composer.json')), true)['scripts']['dev']);
        $this->assertStringContainsString('queue:work itineraries --timeout='.$limits['timeout'], $dev);
    }

    public function test_a_waiting_traveller_is_told_after_thirty_seconds_and_a_lost_job_can_be_restarted(): void
    {
        $trip = $this->trip([$this->city()], '2026-12-10', '2026-12-10');
        $run = $this->submit($trip);
        $status = fn () => $this->getJson(route('traveler.itineraries.run', [$trip, $run]))->assertOk();
        $status()->assertJson(['status' => 'queued', 'notice' => null, 'stalled' => false]);

        $this->travel(31)->seconds();
        $this->assertStringContainsString('longer than usual', $status()->json('notice'));
        $this->get(route('traveler.itineraries.run', [$trip, $run]))->assertSee('longer than usual');

        app(ItineraryGenerationRuns::class)->claim($trip->id, $run->id);
        $this->travel(31)->seconds();
        $this->assertStringContainsString('Still working', $status()->json('notice'));

        // The worker and its job disappear. The open page notices, and trying again keeps the same run.
        DB::table('jobs')->delete();
        $this->travel(11)->minutes();
        $status()->assertJson(['status' => 'queued', 'stalled' => false]);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame($run->id, $this->submit($trip)->id, 'Trying again restarts the same run.');
        $this->assertDatabaseCount('jobs', 1);
        Queue::connection('itineraries')->pop()->fire();
        $this->assertSame('completed', $run->fresh()->status);
    }

    public function test_trying_again_replaces_a_request_queued_for_an_older_planner(): void
    {
        $trip = $this->trip([$this->city()], '2026-12-10', '2026-12-10');
        $old = $this->submit($trip);
        DB::table('generation_runs')->where('id', $old->id)->update(['algorithm_version' => 'older-engine']);
        $this->getJson(route('traveler.itineraries.run', [$trip, $old]))->assertJson(['status' => 'queued', 'stalled' => true]);

        $new = $this->submit($trip);

        $this->assertNotSame($old->id, $new->id);
        $this->assertSame('failed', $old->fresh()->status);
        Artisan::call('queue:work', ['connection' => 'itineraries', '--stop-when-empty' => true, '--sleep' => 0]);
        $this->assertSame('completed', $new->fresh()->status);
    }

    public function test_a_failing_run_is_closed_and_logged_with_its_ids(): void
    {
        Log::spy();
        $trip = $this->trip([$this->city()], '2026-12-10', '2026-12-10');
        $run = $this->submit($trip);
        $snapshot = $run->input_snapshot;
        unset($snapshot['days']);
        DB::table('generation_runs')->where('id', $run->id)->update(['input_snapshot' => json_encode($snapshot)]);

        Queue::connection('itineraries')->pop()->fire();

        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame('generation_error', $run->fresh()->diagnostics['reasons'][0]['code']);
        Log::shouldHaveReceived('log')->withArgs(fn ($level, $message, $context) => $level === 'error' && $context['run_id'] === $run->id
            && $context['trip_id'] === $trip->id)->once();
        $this->get(route('traveler.itineraries.run', [$trip, $run]))->assertSee('Generation failed')->assertSee('Try generation again');
    }

    public function test_a_job_stopped_by_the_worker_timeout_fails_the_run_once_its_lease_ends(): void
    {
        $trip = $this->trip([$this->city()], '2026-12-10', '2026-12-10');
        $run = $this->submit($trip);
        app(ItineraryGenerationRuns::class)->claim($trip->id, $run->id);
        $this->travel(config('planner.queue.lease') + 1)->seconds();

        (new GenerateItinerary($trip->id, $run->id))->failed(new RuntimeException('Job timed out.'));

        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame('attempts_exhausted', $run->fresh()->diagnostics['reasons'][0]['code']);
    }

    /** @param  list<array{string, string, string, string}>  $days  title, description, overnight place, lodging */
    private function package(string $name, array $days): TravelPackage
    {
        $package = TravelPackage::create(['name' => $name, 'slug' => Str::slug($name), 'package_type' => 'cultural_tour', 'duration_days' => count($days),
            'source_key' => 'fixture', 'source_name' => 'Fixture Operator', 'source_url' => 'https://operator.test/'.Str::slug($name),
            'source_url_hash' => hash('sha256', $name), 'external_id' => Str::slug($name), 'import_status' => 'created',
            'source_hash' => str_repeat('a', 64), 'imported_at' => now(), 'attribution' => 'Fixture Operator']);
        $package->forceFill(['is_published' => true, 'review_status' => 'reviewed'])->save();
        foreach ($days as $index => [$title, $description, $to, $lodging]) {
            $package->days()->create(['source_order' => $index + 1, 'day_number' => $index + 1, 'title' => $title, 'description' => $description,
                'to_name' => $to, 'accommodation' => $lodging, 'source_url' => $package->source_url]);
        }

        return $package;
    }
}
