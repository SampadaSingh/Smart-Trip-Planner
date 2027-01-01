<?php

namespace Tests\Feature;

use App\Models\GenerationRun;
use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

/** A reported disruption proposes a new plan for what is left, keeping what already happened. */
class ItineraryReplanningTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = '2026-12-10';

    private array $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2));
        config(['geographic.providers.osrm.url' => 'https://itinerary.example',
            'geographic.providers.osrm.interval' => 0, 'geographic.retries' => 0]);
        Http::preventStrayRequests();
        Http::fake(['https://itinerary.example/table/v1/driving/*' => function ($request) {
            $size = count(explode(';', urldecode(basename(parse_url($request->url(), PHP_URL_PATH)))));

            return Http::response(ItineraryFixture::matrix($size));
        }]);
        Sleep::fake(syncWithCarbon: true);
    }

    public function test_a_delay_keeps_the_finished_visit_and_reschedules_the_rest_as_a_proposal(): void
    {
        $trip = $this->planned();
        $active = $this->active($trip);
        [$first, $second] = $this->visits($active);
        $this->mark($active, $first, 'completed');
        $old = $this->times($active);

        $this->replan($trip, ['type' => 'delay', 'time' => '11:00', 'minutes' => 45])->assertSessionHasNoErrors();

        $proposal = $this->latest($trip);
        $this->assertSame(['draft', 'replan'], [$proposal->status, $proposal->version_reason]);
        $this->assertSame('active', DB::table('itinerary_versions')->find($active->id)->status);
        $new = $this->times($proposal);
        $this->assertSame($old[$first], $new[$first]);
        // 11:00 plus the lost 45 minutes is 11:45 in Kathmandu, which is 06:00 UTC.
        $this->assertGreaterThanOrEqual('2026-12-10 06:00:00', $new[$second]);
        $this->assertDatabaseHas('trip_disruptions', ['trip_id' => $trip->id, 'disruption_type' => 'delay', 'delay_minutes' => 45]);
        $this->get(route('traveler.itineraries.show', [$trip, $proposal->id]))->assertOk()
            ->assertSee('What changes')->assertSee('Disruption history')->assertSee('Activate itinerary');

        $this->post(route('traveler.itineraries.activate', [$trip, $proposal->id]), ['input_revision' => $trip->input_revision,
            'expected_active' => $active->id])->assertSessionHasNoErrors();
        $this->assertSame('completed', DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
            ->where('day.itinerary_version_id', $proposal->id)->where('stop.attraction_id', $first)->value('stop.status'));
        $this->get(route('traveler.itineraries.show', [$trip, $proposal->id]))->assertOk()
            ->assertDontSee('What changes')->assertSee('Disruption history');
    }

    public function test_a_closed_place_is_left_out_and_named(): void
    {
        $trip = $this->planned();
        [$first, $second] = $this->visits($this->active($trip));

        $this->replan($trip, ['type' => 'closure', 'time' => '08:00', 'stop' => 'place-'.$second, 'note' => 'Gate locked'])->assertSessionHasNoErrors();

        $proposal = $this->latest($trip);
        $this->assertSame([$first], $this->visits($proposal));
        $summary = json_decode($proposal->algorithm_summary_json, true);
        $this->assertSame('You reported it as closed.', $summary['unplaced']['place-'.$second]);
        $this->assertContains('place-'.$second, $summary['removed_by_you']);
    }

    public function test_time_that_runs_out_leaves_the_visit_out_with_a_reason(): void
    {
        $trip = $this->planned();
        [$first] = $this->visits($this->active($trip));
        $this->mark($this->active($trip), $first, 'completed');

        $this->replan($trip, ['type' => 'delay', 'time' => '15:30', 'minutes' => 60])->assertSessionHasNoErrors();

        $proposal = $this->latest($trip);
        $this->assertSame([$first], $this->visits($proposal));
        $this->assertNotEmpty(json_decode($proposal->algorithm_summary_json, true)['unplaced']);
    }

    public function test_visits_that_no_longer_fit_today_move_to_a_later_day(): void
    {
        $trip = $this->planned(['end_date' => '2026-12-11']);
        $all = $this->visits($this->active($trip));

        $this->replan($trip, ['type' => 'transport_issue', 'time' => '15:45', 'minutes' => 30])->assertSessionHasNoErrors();

        $proposal = $this->latest($trip);
        $this->assertEqualsCanonicalizing($all, $this->visits($proposal));
        foreach ($this->times($proposal) as $arrival) {
            $this->assertStringStartsWith('2026-12-11', $arrival);
        }
    }

    public function test_staying_longer_at_the_current_place_keeps_it_and_shifts_the_rest_of_the_day(): void
    {
        $trip = $this->planned();
        [$first, $second] = $this->visits($this->active($trip));

        // Not marked as started: saying "I am staying longer here" must still not plan this place again.
        $this->replan($trip, ['type' => 'extra_visit_time', 'time' => '09:45', 'minutes' => 60, 'stop' => 'place-'.$first])->assertSessionHasNoErrors();

        $proposal = $this->latest($trip);
        $this->assertSame([$first, $second], $this->visits($proposal));
        [$here, $next] = $this->events($proposal);
        $this->assertSame(['09:00', '11:00'], [$here['from'], $here['to']]);
        $this->assertGreaterThan('11:00', $next['from']);
        $this->assertSame('in_progress', $this->stops($proposal)->firstWhere('attraction_id', $first)->status);
    }

    public function test_an_overstay_with_no_more_time_needed_replans_from_now_without_a_time_typed(): void
    {
        $trip = $this->planned();
        $active = $this->active($trip);
        [$first] = $this->visits($active);
        // 10:40 in Kathmandu.
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(4, 55));
        $this->mark($active, $first, 'in_progress');

        $this->replan($trip, ['type' => 'extra_visit_time', 'minutes' => 0, 'stop' => 'place-'.$first])->assertSessionHasNoErrors();

        [$here, $next] = $this->events($this->latest($trip));
        $this->assertSame('10:40', $here['to']);
        $this->assertGreaterThan('10:40', $next['from']);
    }

    public function test_the_current_day_offers_a_one_step_replan_on_each_visit_left(): void
    {
        $trip = $this->planned();

        $this->get(route('traveler.itineraries.show', [$trip, $this->active($trip)->id]))->assertOk()
            ->assertSee('Staying longer here?');
    }

    public function test_a_second_longer_stay_builds_on_the_activated_replan(): void
    {
        $trip = $this->planned(['end_date' => '2026-12-11']);
        $active = $this->active($trip);
        $all = $this->visits($active);
        $stay = ['type' => 'extra_visit_time', 'time' => '09:45', 'minutes' => 30, 'stop' => 'place-'.$all[0]];
        $this->replan($trip, $stay)->assertSessionHasNoErrors();
        $this->post(route('traveler.itineraries.activate', [$trip, $this->latest($trip)->id]), ['input_revision' => $trip->input_revision,
            'expected_active' => $active->id])->assertSessionHasNoErrors();

        // Then they stay until the day is over, so what is left goes to the next day.
        $this->replan($trip, ['time' => '15:30', 'minutes' => 60] + $stay)->assertSessionHasNoErrors();

        $proposal = $this->latest($trip);
        $this->assertEqualsCanonicalizing($all, $this->visits($proposal));
        [$here] = $this->events($proposal);
        $this->assertSame(['09:00', '16:30'], [$here['from'], $here['to']]);
        $this->assertStringStartsWith('2026-12-11', $this->times($proposal)[$all[1]]);
    }

    public function test_a_long_trip_replans_within_the_routing_limit(): void
    {
        $catalog = ItineraryFixture::catalog();
        $town = ItineraryFixture::destination('Bigtown', 'city', 27.70, 85.30, 110);
        $this->actingAs(ItineraryFixture::traveler());
        $this->post(route('traveler.trips.store'), ItineraryFixture::draft($catalog, ['budget_amount' => '900000.00',
            'end_date' => '2026-12-29', 'destination_ids' => [$town->id], 'start_latitude' => '27.70', 'start_longitude' => '85.30']))
            ->assertSessionHasNoErrors();
        $trip = Trip::latest('id')->firstOrFail();
        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision,
            'idempotency_key' => (string) Str::uuid(), 'generation_head' => null])->assertSessionHasNoErrors();
        Queue::connection('itineraries')->pop()->fire();
        $this->post(route('traveler.itineraries.activate', [$trip, $this->latest($trip)->id]), ['input_revision' => $trip->input_revision,
            'expected_active' => null])->assertSessionHasNoErrors();
        // More visits than one travel-time request may hold.
        $this->assertGreaterThanOrEqual(60, count($this->visits($this->active($trip))));

        $this->replan($trip, ['type' => 'delay', 'time' => '10:00', 'minutes' => 120])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_a_report_needs_its_details_and_a_visited_place_cannot_be_skipped(): void
    {
        $trip = $this->planned();
        $active = $this->active($trip);
        [$first] = $this->visits($active);
        $this->mark($active, $first, 'completed');

        $this->replan($trip, ['type' => 'delay', 'time' => '11:00'])->assertSessionHasErrors('minutes');
        $this->replan($trip, ['type' => 'skip', 'time' => '11:00', 'stop' => 'place-'.$first])->assertSessionHasErrors('stop');
        $this->assertDatabaseCount('itinerary_versions', 1);
        $this->assertDatabaseCount('trip_disruptions', 0);
    }

    public function test_only_the_owner_can_replan(): void
    {
        $trip = $this->planned();
        $this->actingAs(ItineraryFixture::traveler());

        $this->replan($trip, ['type' => 'delay', 'time' => '11:00', 'minutes' => 10])->assertForbidden();
    }

    private function planned(array $overrides = []): Trip
    {
        $this->catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        $this->post(route('traveler.trips.store'), ItineraryFixture::draft($this->catalog, $overrides + ['budget_amount' => '5000.00']))
            ->assertSessionHasNoErrors();
        $trip = Trip::latest('id')->firstOrFail();
        $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => $trip->refresh()->input_revision,
            'stops' => ItineraryFixture::stops($this->catalog)])->assertOk();
        $trip->refresh();
        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision,
            'idempotency_key' => (string) Str::uuid(), 'generation_head' => null])->assertSessionHasNoErrors();
        Queue::connection('itineraries')->pop()->fire();
        $this->post(route('traveler.itineraries.activate', [$trip, $this->latest($trip)->id]), ['input_revision' => $trip->input_revision,
            'expected_active' => null])->assertSessionHasNoErrors();
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(5, 0));

        return $trip;
    }

    private function replan(Trip $trip, array $report)
    {
        return $this->post(route('traveler.itineraries.replan', [$trip, $this->active($trip)->id]), $report + ['date' => self::DAY,
            'input_revision' => $trip->input_revision, 'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id')]);
    }

    private function mark(object $version, int $attraction, string $status): void
    {
        $stop = DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
            ->where('day.itinerary_version_id', $version->id)->where('stop.attraction_id', $attraction)->value('stop.id');
        $trip = Trip::findOrFail($version->trip_id);
        $this->post(route('traveler.itineraries.progress', [$trip, $version->id, $stop]), ['status' => $status])->assertSessionHasNoErrors();
    }

    private function active(Trip $trip): object
    {
        return DB::table('itinerary_versions')->where('trip_id', $trip->id)->where('status', 'active')->sole();
    }

    private function latest(Trip $trip): object
    {
        return DB::table('itinerary_versions')->where('trip_id', $trip->id)->orderByDesc('id')->first();
    }

    private function stops(object $version)
    {
        return DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
            ->where('day.itinerary_version_id', $version->id)->whereNotNull('stop.attraction_id')
            ->orderBy('day.day_number')->orderBy('stop.stop_order')->get(['stop.attraction_id', 'stop.planned_arrival', 'stop.status']);
    }

    /** @return list<array{from: string, to: string}> the first day's visits in Kathmandu time */
    private function events(object $version): array
    {
        $local = fn (int $time) => now()->setTimestamp($time)->setTimezone('Asia/Kathmandu')->format('H:i');

        return array_values(array_map(fn ($event) => ['from' => $local($event['start']), 'to' => $local($event['end'])],
            array_filter(json_decode($version->algorithm_summary_json, true)['timeline'][self::DAY], fn ($event) => $event['type'] === 'visit')));
    }

    /** @return list<int> */
    private function visits(object $version): array
    {
        return $this->stops($version)->pluck('attraction_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<int, string> */
    private function times(object $version): array
    {
        return $this->stops($version)->pluck('planned_arrival', 'attraction_id')->all();
    }
}
