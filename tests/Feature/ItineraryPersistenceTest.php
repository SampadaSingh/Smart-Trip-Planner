<?php

namespace Tests\Feature;

use App\Models\GenerationRun;
use App\Models\Trip;
use App\Services\Planning\ItineraryGenerationRuns;
use App\Services\Planning\ItineraryGenerator;
use App\Services\Planning\TripItineraries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

/** Saved proposals and selected itineraries stay reachable, and only real planning changes outdate them. */
class ItineraryPersistenceTest extends TestCase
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
            $size = count(explode(';', (string) parse_url($request->url(), PHP_URL_PATH)));

            return Http::response(ItineraryFixture::matrix($size));
        }]);
        Sleep::fake(syncWithCarbon: true);
    }

    public function test_an_unselected_proposal_is_restored_on_every_return_and_is_not_generated_twice(): void
    {
        $trip = $this->trip();
        $this->assertState($trip, TripItineraries::NOT_GENERATED);
        $run = $this->request($trip);
        $this->assertState($trip, TripItineraries::GENERATING);
        $this->get(route('traveler.trips.show', $trip))->assertOk()->assertSee('being generated')->assertDontSee('name="idempotency_key"', false);
        // Pressing Generate again while waiting joins the same request.
        $this->assertSame($run->id, $this->request($trip)->id);
        $this->work();
        $version = $run->fresh()->result_version_id;
        $this->assertNotNull($version);

        // Leaving: a new session has nothing but the database.
        $owner = $trip->user;
        $this->app['session']->flush();
        $this->actingAs($owner);
        $this->assertState($trip, TripItineraries::PROPOSED);
        $url = route('traveler.itineraries.show', [$trip, $version]);
        foreach (range(1, 2) as $visit) {
            $this->get(route('traveler.trips.show', $trip))->assertOk()->assertSee('Review proposal')->assertSee($url)
                ->assertSee('All saved versions (1)')->assertDontSee('name="idempotency_key"', false);
            $this->get($url)->assertOk()->assertSee('Itinerary proposal')->assertSee('Activate itinerary');
            $this->get(route('traveler.itineraries.run', [$trip, $run]))->assertOk()->assertSee('Itinerary proposal');
        }
        $this->assertSame($run->id, $this->request($trip)->id);
        $this->assertDatabaseCount('itinerary_versions', 1);
        $this->assertDatabaseCount('generation_runs', 1);
    }

    public function test_the_selected_itinerary_survives_renames_and_archiving_without_regeneration(): void
    {
        $trip = $this->trip();
        $version = $this->generate($trip);
        $this->activate($trip, $version);
        $revision = $trip->input_revision;

        $this->put(route('traveler.trips.update', $trip), ItineraryFixture::draft($this->catalog, [
            'title' => 'A new name', 'description' => 'Notes for friends', 'input_revision' => $revision,
        ]))->assertSessionHasNoErrors();
        $this->post(route('traveler.trips.archive', $trip), ['input_revision' => $revision])->assertSessionHasNoErrors();
        $this->post(route('traveler.trips.restore', $trip), ['input_revision' => $revision])->assertSessionHasNoErrors();

        $trip->refresh();
        $this->assertSame('A new name', $trip->title);
        $this->assertSame($revision, $trip->input_revision);
        $this->assertState($trip, TripItineraries::SELECTED);
        $this->get(route('traveler.trips.show', $trip))->assertSee('Open active itinerary')->assertSee('matches the current trip')
            ->assertDontSee('Outdated')->assertDontSee('name="idempotency_key"', false);
        $this->get(route('traveler.itineraries.show', [$trip, $version]))->assertSee('Active itinerary')->assertDontSee('is outdated');
        $this->assertDatabaseCount('generation_runs', 1);
    }

    public function test_a_planning_change_outdates_the_itinerary_until_a_new_one_is_made(): void
    {
        $trip = $this->trip();
        $first = $this->generate($trip);
        $this->activate($trip, $first);
        $built = $trip->input_revision;

        $this->put(route('traveler.trips.update', $trip), ItineraryFixture::draft($this->catalog, [
            'traveler_count' => 1, 'input_revision' => $built,
        ]))->assertSessionHasNoErrors();
        $trip->refresh();
        $this->assertSame($built + 1, $trip->input_revision);
        $this->assertState($trip, TripItineraries::OUTDATED);
        // The saved version keeps the revision it was built from; nothing restamps it.
        $this->assertSame($built, json_decode(DB::table('itinerary_versions')->find($first)->algorithm_summary_json, true)['input_revision']);
        $this->get(route('traveler.trips.show', $trip))->assertSee('Outdated')->assertSee('Generate updated itinerary')->assertSee('Open active itinerary');
        $this->get(route('traveler.itineraries.show', [$trip, $first]))->assertOk()->assertSee('is outdated');

        $second = $this->generate($trip);
        $this->assertState($trip, TripItineraries::PROPOSED);
        $this->assertSame('active', DB::table('itinerary_versions')->find($first)->status);
        $this->activate($trip, $second, $first);
        $this->assertState($trip, TripItineraries::SELECTED);
        $this->assertSame('superseded', DB::table('itinerary_versions')->find($first)->status);
        $this->get(route('traveler.trips.show', $trip))->assertSee('Previously active');
    }

    public function test_a_failed_generation_keeps_the_earlier_versions_reachable(): void
    {
        $trip = $this->trip();
        $first = $this->generate($trip);
        $trip->update(['travel_pace' => 'relaxed']);
        $trip->increment('input_revision');
        $run = $this->request($trip);
        app(ItineraryGenerationRuns::class)->queueExhausted($trip->id, $run->id);

        $this->assertState($trip, TripItineraries::FAILED);
        $this->get(route('traveler.trips.show', $trip))->assertSee('last generation failed')->assertSee('Try generation again')
            ->assertSee(route('traveler.itineraries.show', [$trip, $first]));
    }

    public function test_a_late_job_cannot_add_a_version_over_a_newer_result(): void
    {
        $trip = $this->trip();
        $run = $this->request($trip);
        $runs = app(ItineraryGenerationRuns::class);
        $claim = $runs->claim($trip->id, $run->id);
        $result = app(ItineraryGenerator::class)->generate($claim->input_snapshot, fn () => null);
        $this->assertSame('succeeded', $result['status']);
        $newer = $claim->replicate()->forceFill(['idempotency_key' => (string) Str::uuid(), 'status' => GenerationRun::COMPLETED, 'attempt_token' => null]);
        $newer->save();

        $runs->complete($claim, $result);

        $this->assertSame(GenerationRun::CANCELLED, $run->fresh()->status);
        $this->assertSame('superseded', $run->fresh()->failure_reason);
        $this->assertDatabaseCount('itinerary_versions', 0);
    }

    public function test_saving_an_edit_drops_a_generation_still_waiting(): void
    {
        $trip = $this->trip();
        $version = $this->generate($trip);
        // A catalog change makes the same trip settings a new request.
        $this->catalog['places'][0]->update(['name' => 'Renamed museum']);
        $waiting = $this->request($trip);
        $this->assertSame('queued', $waiting->status);

        $summary = json_decode(DB::table('itinerary_versions')->find($version)->algorithm_summary_json, true);
        $orders = collect($summary['timeline'])->map(fn ($events) => array_values(array_column(
            array_filter($events, fn ($event) => $event['type'] === 'visit'), 'id')))->all();
        $edited = $this->postJson(route('traveler.itineraries.edit', [$trip, $version]), [
            'input_revision' => $trip->input_revision, 'generation_head' => $waiting->id, 'orders' => $orders,
        ])->assertOk()->json('version_id');

        $this->assertSame(GenerationRun::CANCELLED, $waiting->fresh()->status);
        $this->work();
        $this->assertDatabaseCount('itinerary_versions', 2);
        $this->assertSame($edited, app(TripItineraries::class)->for($trip->fresh())['proposal']->id);
    }

    public function test_the_trip_page_can_start_follow_cancel_and_retry_a_generation_without_leaving(): void
    {
        $trip = $this->trip();
        $this->get(route('traveler.trips.show', $trip))->assertOk()->assertSee('data-generate', false)->assertSee('data-generation-title', false);
        $key = (string) Str::uuid();
        $body = ['input_revision' => $trip->input_revision, 'idempotency_key' => $key, 'generation_head' => null];
        $first = $this->postJson(route('traveler.itineraries.store', $trip), $body)->assertStatus(202)
            ->assertJsonPath('status', 'queued')->assertJsonPath('finished', false)->assertJsonPath('step', 0)->json();
        // A double submit is the same request.
        $this->postJson(route('traveler.itineraries.store', $trip), $body)->assertStatus(202)->assertJsonPath('id', $first['id']);
        $this->assertDatabaseCount('generation_runs', 1);

        $this->postJson($first['cancel_url'])->assertOk()->assertJsonPath('status', 'cancelled')
            ->assertJsonPath('message', 'This request was cancelled.');
        $second = $this->postJson(route('traveler.itineraries.store', $trip), ['idempotency_key' => (string) Str::uuid(),
            'generation_head' => $first['id']] + $body)->assertStatus(202)->json();
        $this->assertNotSame($first['id'], $second['id']);
        app(ItineraryGenerationRuns::class)->queueExhausted($trip->id, $second['id']);
        $this->getJson($second['status_url'])->assertOk()->assertJsonPath('finished', true)->assertJsonPath('url', null)
            ->assertJsonPath('message', 'We could not finish your itinerary this time. Your trip is saved.');

        $third = $this->postJson(route('traveler.itineraries.store', $trip), ['idempotency_key' => (string) Str::uuid(),
            'generation_head' => $second['id']] + $body)->assertStatus(202)->json();
        $this->work();
        $this->work();
        $this->work();
        $version = GenerationRun::findOrFail($third['id'])->result_version_id;
        $this->getJson($third['status_url'])->assertJsonPath('status', 'completed')->assertJsonPath('current', true)
            ->assertJsonPath('url', route('traveler.itineraries.show', [$trip, $version]));

        $trip->increment('input_revision');
        $this->getJson($third['status_url'])->assertJsonPath('current', false);
        $this->postJson(route('traveler.itineraries.store', $trip), ['idempotency_key' => (string) Str::uuid()] + $body)->assertStatus(409);
    }

    public function test_long_start_addresses_are_shown_short_and_kept_in_full(): void
    {
        $trip = $this->trip();
        $full = 'Kalanki, कलंकी, Kathmandu-14, Kathmandu Metropolitan City, Kathmandu District, Bagmati Province, 44614, Nepal';
        $this->put(route('traveler.trips.update', $trip), ItineraryFixture::draft($this->catalog, [
            'start_location_text' => $full, 'input_revision' => $trip->input_revision,
        ]))->assertSessionHasNoErrors();
        $trip->refresh();
        $version = $this->generate($trip);

        $this->assertSame($full, $trip->start_location_text);
        foreach ([route('traveler.trips.show', $trip), route('traveler.itineraries.show', [$trip, $version]),
            route('traveler.itineraries.print', [$trip, $version]), route('traveler.itineraries.calendar', [$trip, $version])] as $url) {
            $this->get($url)->assertOk()->assertSee('Kalanki, Kathmandu')->assertDontSee('Bagmati Province');
        }
        // The editable field still holds what will be saved.
        $this->get(route('traveler.trips.edit', $trip))->assertSee($full);
    }

    private function trip(): Trip
    {
        $this->catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        $this->post(route('traveler.trips.store'), ItineraryFixture::draft($this->catalog))->assertSessionHasNoErrors();
        $trip = Trip::latest('id')->firstOrFail();
        $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => 1, 'stops' => ItineraryFixture::stops($this->catalog)])->assertOk();

        return $trip->refresh();
    }

    private function request(Trip $trip): GenerationRun
    {
        $key = (string) Str::uuid();
        $response = $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision,
            'idempotency_key' => $key, 'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id')])->assertSessionHasNoErrors();
        $id = (int) basename((string) $response->headers->get('Location'));

        return GenerationRun::findOrFail($id);
    }

    private function work(): void
    {
        Queue::connection('itineraries')->pop()?->fire();
    }

    private function generate(Trip $trip): int
    {
        $run = $this->request($trip);
        $this->work();
        $this->assertSame(GenerationRun::COMPLETED, $run->fresh()->status);

        return $run->fresh()->result_version_id;
    }

    private function activate(Trip $trip, int $version, ?int $prior = null): void
    {
        $this->post(route('traveler.itineraries.activate', [$trip, $version]), [
            'input_revision' => $trip->input_revision, 'expected_active' => $prior,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function assertState(Trip $trip, string $state): void
    {
        $this->assertSame($state, app(TripItineraries::class)->for($trip->fresh())['state']);
    }
}
