<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\GenerationRun;
use App\Models\Trip;
use App\Services\Planning\ItinerarySync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Tests\Support\ItineraryFixture;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

/** Places saved to a trip after it was planned join the active itinerary without regenerating it. */
class ItinerarySyncTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_one_saved_place_joins_the_active_itinerary_and_keeps_the_rest(): void
    {
        $trip = $this->planned();
        $first = $this->active($trip);
        $before = $this->visits($first);
        $added = $this->place('fixture-extra');
        $this->save($trip, [...ItineraryFixture::stops($this->catalog), $this->choice($added)]);

        $this->get(route('traveler.itineraries.show', [$trip, $first->id]))->assertOk()
            ->assertSee('data-itinerary-sync', false)->assertSee('data-auto', false)->assertDontSee('is outdated');
        $this->get(route('traveler.trips.show', $trip))->assertSee('Update my itinerary')->assertDontSee('name="idempotency_key"', false);
        $this->followingRedirects()->post(route('traveler.itineraries.sync', $trip), ['input_revision' => $trip->input_revision,
            'generation_head' => GenerationRun::max('id')])->assertOk()->assertSee('1 place added.');
        $this->followingRedirects = false;

        $second = $this->active($trip);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame('superseded', DB::table('itinerary_versions')->find($first->id)->status);
        $this->assertSame('replan', $second->version_reason);
        // Earlier visits stay in their order; only the new one is slotted in.
        $this->assertSame($before, array_values(array_diff($this->visits($second), [$added->id])));
        $this->assertContains($added->id, $this->visits($second));
        $this->assertSame($trip->input_revision, $this->summary($second)['input_revision']);
        $this->assertMapMatchesSchedule($second);
        $this->assertDatabaseHas('trip_attraction_preferences', ['trip_id' => $trip->id, 'attraction_id' => $added->id]);
        $this->get(route('traveler.itineraries.show', [$trip, $second->id]))->assertOk()
            ->assertDontSee('data-itinerary-sync', false)->assertDontSee('is outdated')->assertSee($added->name);

        // Coming back again changes nothing.
        $this->sync($trip);
        $this->assertDatabaseCount('itinerary_versions', 2);
    }

    public function test_several_saved_places_are_added_together_and_visit_progress_is_kept(): void
    {
        $trip = $this->planned();
        $first = $this->active($trip);
        $done = $this->visits($first)[0];
        DB::table('itinerary_stops')->where('attraction_id', $done)->update(['status' => 'skipped']);
        $added = [$this->place('fixture-extra'), $this->place('fixture-other')];
        $this->save($trip, [...ItineraryFixture::stops($this->catalog), ...array_map($this->choice(...), $added)]);
        $this->sync($trip)->assertSessionHas('status', '2 places added.');

        $second = $this->active($trip);
        $this->assertSame($done, $this->visits($second)[0]);
        $this->assertCount(4, $this->visits($second));
        $this->assertSame('skipped', DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
            ->where('day.itinerary_version_id', $second->id)->where('stop.attraction_id', $done)->value('stop.status'));
        $this->assertMapMatchesSchedule($second);
    }

    public function test_saving_the_same_place_twice_does_not_duplicate_it(): void
    {
        $trip = $this->planned();
        $added = $this->place('fixture-extra');
        $choices = [...ItineraryFixture::stops($this->catalog), $this->choice($added)];
        $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => $trip->input_revision,
            'stops' => [...$choices, $this->choice($added)]])->assertUnprocessable();
        $this->save($trip, $choices);
        $this->sync($trip);
        $revision = $trip->input_revision;
        $this->save($trip, $choices);

        $this->assertSame($revision, $trip->input_revision);
        $this->assertNull(app(ItinerarySync::class)->pending($trip));
        $this->assertSame(1, count(array_keys($this->visits($this->active($trip)), $added->id)));
        $this->assertSame(1, DB::table('trip_attraction_preferences')->where('attraction_id', $added->id)->count());
    }

    public function test_removing_a_saved_choice_takes_only_that_visit_out(): void
    {
        $trip = $this->planned();
        $added = $this->place('fixture-extra');
        $this->save($trip, [...ItineraryFixture::stops($this->catalog), $this->choice($added)]);
        $this->sync($trip);
        $with = $this->visits($this->active($trip));
        $this->save($trip, ItineraryFixture::stops($this->catalog));
        $this->sync($trip)->assertSessionHas('status', '1 place removed.');

        $now = $this->active($trip);
        $this->assertSame(array_values(array_diff($with, [$added->id])), $this->visits($now));
        $this->assertMapMatchesSchedule($now);
    }

    public function test_locked_times_are_preserved(): void
    {
        $trip = $this->planned();
        $first = $this->active($trip);
        $summary = $this->summary($first);
        $orders = collect($summary['timeline'])->map(fn ($events) => array_values(array_column(
            array_filter($events, fn ($event) => $event['type'] === 'visit'), 'id')))->all();
        $visit = collect($summary['timeline']['2026-12-10'])->last(fn ($event) => $event['type'] === 'visit');
        $start = intdiv($visit['start'], 60) * 60 + 1800;
        $time = now('Asia/Kathmandu')->setTimestamp($start)->format('H:i');
        $edited = $this->postJson(route('traveler.itineraries.edit', [$trip, $first->id]), ['input_revision' => $trip->input_revision,
            'generation_head' => GenerationRun::max('id'), 'orders' => $orders, 'locks' => [$visit['id'] => $time]])->assertOk()->json('version_id');
        $this->activate($trip, $edited, $first->id);

        $this->save($trip, [...ItineraryFixture::stops($this->catalog), $this->choice($this->place('fixture-extra'))]);
        $this->sync($trip)->assertSessionHasNoErrors();

        $now = $this->summary($this->active($trip));
        $this->assertSame($time, $now['locks'][$visit['id']]);
        $this->assertSame($start, collect($now['timeline']['2026-12-10'])->firstWhere('id', $visit['id'])['start']);
    }

    public function test_a_place_that_cannot_fit_is_reported_and_nothing_else_is_lost(): void
    {
        $trip = $this->planned(['budget_amount' => '750.00']);
        $before = $this->visits($this->active($trip));
        $added = $this->place('fixture-extra');
        $this->save($trip, [...ItineraryFixture::stops($this->catalog), $this->choice($added)]);
        $this->sync($trip)->assertSessionHas('status', '1 place could not fit.');

        $now = $this->active($trip);
        $this->assertSame($before, $this->visits($now));
        $this->get(route('traveler.itineraries.show', [$trip, $now->id]))->assertOk()
            ->assertSee('Saved choices not in this itinerary')->assertSee($added->name)->assertSee('exceed your trip budget');
        $this->assertDatabaseHas('trip_attraction_preferences', ['trip_id' => $trip->id, 'attraction_id' => $added->id]);
    }

    public function test_a_visit_removed_in_the_editor_is_not_put_back(): void
    {
        $trip = $this->planned();
        $first = $this->active($trip);
        $gone = $this->catalog['places'][1]->id;
        $orders = ['2026-12-10' => ['place-'.$this->catalog['places'][0]->id]];
        $edited = $this->postJson(route('traveler.itineraries.edit', [$trip, $first->id]), ['input_revision' => $trip->input_revision,
            'generation_head' => GenerationRun::max('id'), 'orders' => $orders, 'removed' => ['place-'.$gone]])->assertOk()->json('version_id');
        $this->activate($trip, $edited, $first->id);
        $this->save($trip, [...ItineraryFixture::stops($this->catalog), $this->choice($this->place('fixture-extra'))]);
        $this->sync($trip);

        $this->assertNotContains($gone, $this->visits($this->active($trip)));
    }

    public function test_changed_trip_settings_still_need_a_full_generation(): void
    {
        $trip = $this->planned();
        $first = $this->active($trip);
        $this->put(route('traveler.trips.update', $trip), ItineraryFixture::draft($this->catalog, [
            'budget_amount' => '5000.00', 'traveler_count' => 1, 'input_revision' => $trip->input_revision,
        ]))->assertSessionHasNoErrors();
        $trip->refresh();

        $this->get(route('traveler.itineraries.show', [$trip, $first->id]))->assertSee('is outdated')->assertDontSee('data-itinerary-sync', false);
        $this->sync($trip);
        $this->assertDatabaseCount('itinerary_versions', 1);
    }

    public function test_explore_keeps_linking_to_the_active_itinerary_after_a_save(): void
    {
        $trip = $this->planned();
        $first = $this->active($trip);
        $this->save($trip, [...ItineraryFixture::stops($this->catalog), $this->choice($this->place('fixture-extra'))]);

        $this->get(route('geographic.explore', ['trip_id' => $trip->id]))->assertOk()
            ->assertSee(route('traveler.itineraries.show', [$trip, $first->id]), false);
    }

    private function planned(array $overrides = []): Trip
    {
        $this->catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        $this->post(route('traveler.trips.store'), ItineraryFixture::draft($this->catalog, $overrides + ['budget_amount' => '5000.00']))
            ->assertSessionHasNoErrors();
        $trip = Trip::latest('id')->firstOrFail();
        $this->save($trip, ItineraryFixture::stops($this->catalog));
        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision,
            'idempotency_key' => (string) Str::uuid(), 'generation_head' => null])->assertSessionHasNoErrors();
        Queue::connection('itineraries')->pop()->fire();
        $this->activate($trip, (int) DB::table('itinerary_versions')->where('trip_id', $trip->id)->value('id'));

        return $trip;
    }

    private function place(string $slug): Attraction
    {
        $place = PlanningCatalogFixture::attraction($slug);
        $place->update(['name' => Str::headline($slug), 'latitude' => 27.715, 'longitude' => 85.315]);

        return $place;
    }

    private function choice(Attraction $place): array
    {
        return ['attraction_id' => $place->id, 'preference_type' => 'preferred', 'is_selected' => true];
    }

    private function save(Trip $trip, array $choices): void
    {
        $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => $trip->refresh()->input_revision, 'stops' => $choices])->assertOk();
        $trip->refresh();
    }

    private function sync(Trip $trip)
    {
        return $this->post(route('traveler.itineraries.sync', $trip), ['input_revision' => $trip->input_revision,
            'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id')])->assertRedirect();
    }

    private function activate(Trip $trip, int $version, ?int $prior = null): void
    {
        $this->post(route('traveler.itineraries.activate', [$trip, $version]), ['input_revision' => $trip->input_revision, 'expected_active' => $prior])
            ->assertSessionHasNoErrors();
    }

    private function active(Trip $trip): object
    {
        return DB::table('itinerary_versions')->where('trip_id', $trip->id)->where('status', 'active')->sole();
    }

    private function summary(object $version): array
    {
        return json_decode($version->algorithm_summary_json, true);
    }

    /** @return list<int> attraction IDs in schedule order */
    private function visits(object $version): array
    {
        return DB::table('itinerary_stops as stop')->join('itinerary_days as day', 'day.id', '=', 'stop.itinerary_day_id')
            ->where('day.itinerary_version_id', $version->id)->whereNotNull('stop.attraction_id')
            ->orderBy('day.day_number')->orderBy('stop.stop_order')->pluck('stop.attraction_id')->map(fn ($id) => (int) $id)->all();
    }

    /** The map draws the saved legs and points; both must cover exactly the scheduled visits. */
    private function assertMapMatchesSchedule(object $version): void
    {
        $visits = $this->visits($version);
        $ends = DB::table('itinerary_route_segments as leg')->join('itinerary_stops as stop', 'stop.id', '=', 'leg.to_stop_id')
            ->where('leg.itinerary_version_id', $version->id)->whereNotNull('stop.attraction_id')->pluck('stop.attraction_id')->map(fn ($id) => (int) $id)->all();
        $this->assertEqualsCanonicalizing($visits, $ends);
        foreach ($visits as $id) {
            $this->assertArrayHasKey('place-'.$id, $this->summary($version)['points']);
        }
    }
}
