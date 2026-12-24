<?php

namespace Tests\Feature;

use App\Jobs\GenerateItinerary;
use App\Models\GenerationRun;
use App\Models\InterestTag;
use App\Models\TransportMode;
use App\Models\Trip;
use App\Services\Planning\AttractionRanker;
use App\Services\Planning\ItineraryGenerationRuns;
use App\Services\Planning\ItineraryGenerator;
use App\Services\Planning\ItineraryInput;
use Database\Seeders\RoadTransportModeSeeder;
use Illuminate\Database\QueryException;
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
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

class ItineraryGenerationTest extends TestCase
{
    use RefreshDatabase;

    private const MATRIX = 'https://itinerary.example/table/v1/driving/*';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2));
        config(['geographic.providers.osrm.url' => 'https://itinerary.example',
            'geographic.providers.osrm.interval' => 0, 'geographic.retries' => 0]);
        Http::preventStrayRequests();
        Sleep::fake(syncWithCarbon: true);
    }

    public function test_validated_proposal_persists_as_a_draft_and_can_be_activated_and_reopened(): void
    {
        [$trip, $catalog] = $this->draft();
        $this->matrix();
        $job = $this->requestRun($trip);
        $this->assertSame('queued', $job->status);
        $this->getJson(route('traveler.itineraries.run', [$trip, $job]))->assertJsonPath('status', 'queued');
        // Generation uses the reviewed evidence saved on submit, even after the catalog is changed.
        $catalog['places'][0]->update(['name' => 'Later catalog title', 'entrance_fee' => '900.00']);
        $this->work();

        $version = $this->version($job);
        $this->assertSame('draft', $version->status);
        $this->assertEquals(700, $version->total_estimated_cost);
        $this->assertDatabaseCount('itinerary_days', 1);
        $this->assertDatabaseCount('expense_estimates', 5);
        $this->assertDatabaseCount('algorithm_runs', 3);
        $this->assertDatabaseCount('itinerary_route_segments', 3);
        $this->assertDatabaseHas('itinerary_route_segments', ['itinerary_version_id' => $version->id, 'routing_provider' => 'osrm', 'routing_profile' => 'driving']);
        $this->assertDatabaseHas('expense_estimates', ['category' => 'entrance_fee', 'quantity' => 2, 'unit_cost' => 100, 'total_cost' => 200]);
        $this->get(route('traveler.itineraries.run', [$trip, $job]))->assertOk()->assertSee('Itinerary proposal')
            ->assertSee('Fixture Museum (synthetic)')->assertSee('Day 1')->assertSee('Omitted places')->assertSee('Planning assumptions');
        $this->activate($trip, $version->id)->assertRedirect();
        $this->activate($trip, $version->id)->assertRedirect();
        $this->get(route('traveler.itineraries.show', [$trip, $version->id]))->assertOk()->assertSee('Active itinerary')->assertDontSee('Activate itinerary');
        $this->get(route('traveler.trips.show', $trip))->assertSee('Open active itinerary');
        $this->assertSame($job->input_snapshot, $job->fresh()->input_snapshot);
        Http::assertSentCount(1);
    }

    public function test_an_unaffordable_must_visit_and_missing_roads_still_give_a_plan_and_never_replace_the_active_one(): void
    {
        [$trip, $catalog] = $this->draft();
        $this->matrix();
        $active = $this->versionAfterWork($this->requestRun($trip));
        $this->activate($trip, $active->id)->assertRedirect();
        $catalog['places'][0]->update(['entrance_fee' => '600.00']);
        $run = $this->requestRun($trip);
        $this->work();
        // The must-visit fee alone is over the budget. The rest of the trip is still planned and the reason is exact.
        $this->assertNotContains('place-'.$catalog['places'][0]->id, $this->visitIds($this->version($run)));
        $this->get(route('traveler.itineraries.run', [$trip, $run]))->assertSee('Must-visit places that did not fit')
            ->assertSee('does not cover this must-visit place')->assertSee('Needs NPR 1,200.00');
        $catalog['places'][0]->update(['entrance_fee' => '50.00']);
        $this->matrix(unreachable: true);
        $another = $this->requestRun($trip);
        $this->work();
        // Without any road data the journey is estimated and says so. No place is scheduled over an unknown road.
        $estimated = $this->version($another);
        $this->assertSame([], $this->visitIds($estimated));
        $legs = DB::table('itinerary_route_segments')->where('itinerary_version_id', $estimated->id)->get();
        $this->assertNotEmpty($legs);
        $this->assertSame(['estimated'], $legs->pluck('route_status')->unique()->all());
        $this->get(route('traveler.itineraries.run', [$trip, $another]))->assertSee('estimated travel time because no usable road route was available');
        $this->assertDatabaseCount('itinerary_versions', 3);
        $this->assertDatabaseHas('itinerary_versions', ['id' => $active->id, 'status' => 'active']);
    }

    public function test_transport_uses_date_effective_road_fares_and_missing_fares_are_kept_as_not_priced(): void
    {
        [$trip, $catalog] = $this->draft(['end_date' => '2026-12-11']);
        $catalog['rate']->update(['effective_to' => '2026-12-10']);
        $this->matrix();
        $unpriced = $this->requestRun($trip);
        $partial = $this->versionAfterWork($unpriced);
        $legs = DB::table('itinerary_route_segments')->where('itinerary_version_id', $partial->id);
        $this->assertGreaterThan(0, (clone $legs)->whereNull('estimated_cost')->count(), 'The leg stays in the plan without a price.');
        $this->assertGreaterThan(0, (clone $legs)->whereNotNull('estimated_cost')->count());
        $this->assertEquals($partial->total_estimated_cost, DB::table('expense_estimates')->where('itinerary_version_id', $partial->id)->sum('total_cost'));
        $this->get(route('traveler.itineraries.run', [$trip, $unpriced]))->assertSee('Not priced');
        $catalog['rate']->replicate()->fill(['effective_from' => '2026-12-11', 'effective_to' => null, 'base_fare' => '60.00'])->save();
        $run = $this->requestRun($trip);
        $version = $this->versionAfterWork($run);
        $this->assertDatabaseHas('expense_estimates', ['itinerary_version_id' => $version->id, 'total_cost' => 60]);
        $this->assertSame(2, DB::table('itinerary_days')->where('itinerary_version_id', $version->id)->count());
        $this->assertSame(0, DB::table('itinerary_route_segments')->where('itinerary_version_id', $version->id)->whereNull('estimated_cost')->count());
        $stop = DB::table('itinerary_stops')->join('itinerary_days', 'itinerary_days.id', '=', 'itinerary_stops.itinerary_day_id')
            ->where('itinerary_days.itinerary_version_id', $version->id)->where('stop_type', 'attraction')->first(['itinerary_stops.id']);
        DB::table('itinerary_stops')->where('id', $stop->id)->update(['status' => 'completed']);
        $this->get(route('traveler.itineraries.show', [$trip, $version->id]))
            ->assertSee('Day 1')->assertSee('Day 2')->assertSee('Dec 11, 2026')
            ->assertSee('Visited')->assertSee('Explore Attractions')
            ->assertSee('data-itinerary-panel="map"', false)
            ->assertSee('--day-color: #8054b3', false)
            ->assertSee('saved schedule')->assertSee('Current road preview (not saved)')
            ->assertSee('data-itinerary-panel="day" aria-pressed="true">Plan', false);
    }

    public function test_provider_retries_are_bounded_and_the_last_one_accepts_estimates(): void
    {
        [$trip] = $this->draft();
        $this->matrix();
        $active = $this->versionAfterWork($this->requestRun($trip));
        $this->activate($trip, $active->id);
        $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => $trip->input_revision, 'stops' => [
            ['attraction_id' => $trip->attractions()->first()->id, 'preference_type' => 'must_visit', 'is_selected' => true],
        ]])->assertOk();
        $trip->refresh();
        Cache::flush();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([self::MATRIX => Http::sequence()->pushStatus(503)->pushStatus(503)->pushStatus(503)->push(ItineraryFixture::matrix(5))]);
        $run = $this->requestRun($trip);
        $this->work();
        $this->assertSame('queued', $run->fresh()->status);
        $this->travel(6)->seconds();
        $this->work();
        $this->travel(11)->seconds();
        $this->work();
        $proposal = $this->version($run);
        $this->assertSame(3, $run->attempts);
        $this->assertSame('draft', $proposal->status);
        $this->assertSame(0, DB::table('itinerary_route_segments')->where('itinerary_version_id', $proposal->id)->where('route_status', 'available')->count());
        $this->assertSame(4, $run->diagnostics['coverage']['level']);
        $this->get(route('traveler.itineraries.run', [$trip, $run]))->assertSee('estimated travel time');
        $this->assertDatabaseHas('itinerary_versions', ['id' => $active->id, 'status' => 'active']);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_duplicate_submissions_and_deliveries_are_idempotent(): void
    {
        [$trip] = $this->draft();
        $this->matrix();
        $key = (string) Str::uuid();
        $run = $this->requestRun($trip, $key);
        $this->post(route('traveler.itineraries.store', $trip), $this->submission($trip, $key))->assertRedirect(route('traveler.itineraries.run', [$trip, $run]));
        $this->post(route('traveler.itineraries.store', $trip), $this->submission($trip, (string) Str::uuid()))->assertRedirect(route('traveler.itineraries.run', [$trip, $run]));
        $this->assertDatabaseCount('jobs', 1);
        Queue::connection('itineraries')->push(new GenerateItinerary($trip->id, $run->id));
        $this->work();
        $this->work();
        $this->assertDatabaseCount('generation_runs', 1);
        $this->assertDatabaseCount('itinerary_versions', 1);
        Http::assertSentCount(1);
    }

    public function test_revision_changes_before_and_during_a_job_or_after_a_proposal_preserve_the_active_version(): void
    {
        [$trip, $catalog] = $this->draft();
        $this->matrix();
        $active = $this->versionAfterWork($this->requestRun($trip));
        $this->activate($trip, $active->id)->assertRedirect();
        $catalog['places'][0]->update(['entrance_fee' => '80.00']);
        $proposal = $this->versionAfterWork($this->requestRun($trip));
        $catalog['places'][0]->update(['entrance_fee' => '60.00']);
        $queued = $this->requestRun($trip);
        $this->changeStops($trip, $catalog);
        $this->work();
        $this->assertSame('revision_changed', $queued->fresh()->diagnostics['reasons'][0]['code']);
        $this->activate($trip, $proposal->id, $active->id)->assertConflict();
        $this->get(route('traveler.itineraries.show', [$trip, $proposal->id]))->assertSee('This itinerary is outdated')->assertDontSee('Activate itinerary');
        $run = $this->requestRun($trip);
        $service = app(ItineraryGenerationRuns::class);
        $claim = $service->claim($trip->id, $run->id);
        $this->assertSame('processing', $run->fresh()->status);
        $this->travel(2)->seconds();
        $result = app(ItineraryGenerator::class)->generate($claim->input_snapshot);
        $this->changeStops($trip, $catalog, true);
        $service->complete($claim, $result);
        $this->assertSame('revision_changed', $run->fresh()->diagnostics['reasons'][0]['code']);
        $this->assertDatabaseCount('itinerary_versions', 2);
        $this->assertDatabaseHas('itinerary_versions', ['id' => $active->id, 'status' => 'active']);
    }

    public function test_access_is_scoped_to_owner_and_parent_trip_and_unready_draft_is_rejected(): void
    {
        [$trip, $catalog] = $this->draft();
        $this->matrix();
        $run = $this->requestRun($trip);
        $version = $this->versionAfterWork($run);
        $this->actingAs(ItineraryFixture::traveler());
        $this->post(route('traveler.itineraries.store', $trip), [])->assertForbidden();
        $this->getJson(route('traveler.itineraries.run', [$trip, $run]))->assertForbidden();
        $this->get(route('traveler.itineraries.show', [$trip, $version->id]))->assertForbidden();
        $this->activate($trip, $version->id)->assertForbidden();
        $other = $this->createTrip($catalog, ['start_location_text' => 'Somewhere unknown', 'start_latitude' => null, 'start_longitude' => null]);
        $this->get(route('traveler.itineraries.run', [$other, $run]))->assertNotFound();
        $this->get(route('traveler.itineraries.show', [$other, $version->id]))->assertNotFound();
        $this->activate($other, $version->id)->assertNotFound();
        $this->postJson(route('traveler.itineraries.store', $other), $this->submission($other, (string) Str::uuid()))
            ->assertUnprocessable()->assertJsonValidationErrors('generation');
        $this->assertDatabaseCount('generation_runs', 1);
    }

    public function test_persistence_rolls_back_every_child_when_a_late_write_fails(): void
    {
        [$trip] = $this->draft();
        $this->matrix();
        $run = $this->requestRun($trip);
        DB::unprepared("CREATE TEMP TRIGGER break_itinerary_algorithm BEFORE INSERT ON algorithm_runs BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
        try {
            $this->work();
        } finally {
            DB::unprepared('DROP TRIGGER break_itinerary_algorithm');
        }
        $this->assertSame('failed', $run->fresh()->status);
        foreach (['itinerary_versions', 'itinerary_days', 'itinerary_stops', 'itinerary_route_segments', 'expense_estimates', 'algorithm_runs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_a_failed_enqueue_leaves_no_orphaned_queued_run(): void
    {
        [$trip] = $this->draft();
        DB::unprepared("CREATE TEMP TRIGGER break_itinerary_queue BEFORE INSERT ON jobs BEGIN SELECT RAISE(ABORT, 'fixture enqueue failure'); END");
        try {
            $this->withoutExceptionHandling()->post(route('traveler.itineraries.store', $trip), $this->submission($trip, (string) Str::uuid()));
            $this->fail('The database queue accepted the fixture job.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('fixture enqueue failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER break_itinerary_queue');
        }
        $this->assertDatabaseCount('generation_runs', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_expired_worker_cannot_publish_after_another_delivery_claims_the_run(): void
    {
        [$trip] = $this->draft();
        $this->matrix();
        $run = $this->requestRun($trip);
        $service = app(ItineraryGenerationRuns::class);
        $abandoned = $service->claim($trip->id, $run->id);
        $this->assertNull($service->claim($trip->id, $run->id));
        $this->travel((int) config('planner.queue.lease') + 1)->seconds();
        $replacement = $service->claim($trip->id, $run->id);
        $service->complete($abandoned, ['status' => 'failed', 'diagnostics' => []]);
        $this->assertSame($replacement->attempt_token, $run->fresh()->attempt_token);
        $this->assertSame('processing', $run->fresh()->status);
    }

    public function test_initial_generation_discovers_reviewed_attractions_without_manual_stops_and_captures_preferences(): void
    {
        $catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        $trip = $this->createTrip($catalog, ['budget_amount' => '2000.00', 'travel_pace' => 'relaxed',
            'interests' => [['tag_id' => $catalog['places'][0]->tags->first()->id, 'weight' => '0.8']]]);
        $this->matrix();

        $run = $this->requestRun($trip);
        $version = $this->versionAfterWork($run);

        $this->assertSame([], $trip->attractions()->pluck('attractions.id')->all());
        $input = $run->input_snapshot;
        $this->assertCount(3, $input['attractions']);
        $this->assertSame(200000, $input['budget_minor']);
        $this->assertSame(2, $input['travelers']);
        $this->assertSame('relaxed', $input['pace']);
        $this->assertSame('driving', $input['mode']['profile']);
        $this->assertEquals(0.8, array_values($input['interests'])[0]);
        $this->assertSame('08:00', $input['days']['2026-12-10']['start']);
        $this->assertSame('16:00', $input['days']['2026-12-10']['end']);
        $this->assertSame('27.6900000', $input['points']['start']['latitude']);
        $this->get(route('traveler.itineraries.show', [$trip, $version->id]))->assertSee('Day 1')->assertSee('Fixture Museum (synthetic)');
        $this->assertLessThanOrEqual(2000, (float) $version->total_estimated_cost);
        $this->assertLessThanOrEqual(3, DB::table('itinerary_stops')->where('stop_type', 'attraction')->count());
    }

    public function test_reference_constraints_report_unresolved_start_missing_catalog_without_fabricating_a_plan_and_price_no_oversized_taxi_party(): void
    {
        $catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        $trip = $this->createTrip($catalog, ['start_date' => '2026-12-09', 'end_date' => '2026-12-11',
            'traveler_count' => 5, 'budget_amount' => '30000.00', 'start_latitude' => null, 'start_longitude' => null]);
        $this->post(route('traveler.itineraries.store', $trip), $this->submission($trip, (string) Str::uuid()))
            ->assertSessionHasErrors('generation');
        $this->assertDatabaseCount('generation_runs', 0);
        // Change only this isolated fixture, never the saved reference trip.
        $trip->update(['start_latitude' => '27.69', 'start_longitude' => '85.29']);
        $this->matrix();
        $run = $this->requestRun($trip);
        $version = $this->versionAfterWork($run);
        // Five people do not fit the reviewed vehicle rate, so no price is invented for any leg.
        $this->assertSame(0, DB::table('itinerary_route_segments')->where('itinerary_version_id', $version->id)->whereNotNull('estimated_cost')->count());
        $this->get(route('traveler.itineraries.run', [$trip, $run]))->assertSee('Not priced');
        // Strict mode: without provisional attractions, unreviewed hours block generation.
        config(['travel.provisional_attractions.enabled' => false]);
        foreach ($catalog['places'] as $place) {
            $place->update(['hours_status' => 'unknown']);
        }
        $missing = $this->requestRun($trip);
        $this->work();
        // The gap is named, no unreviewed place is scheduled, and the traveller still gets the journey.
        $this->get(route('traveler.itineraries.run', [$trip, $missing]))->assertSee('No suitable reviewed attraction')->assertSee('structured hours');
        $this->assertSame([], $this->visitIds($this->version($missing)));
    }

    public function test_unreviewed_attractions_are_scheduled_provisionally_with_visible_assumptions(): void
    {
        $catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        foreach ($catalog['places'] as $place) {
            $place->update(['readiness_status' => 'needs_review', 'verification_status' => 'needs_review',
                'hours_status' => 'unknown', 'estimated_visit_minutes' => null, 'entrance_fee' => null]);
        }
        $trip = $this->createTrip($catalog, ['budget_amount' => '2000.00']);
        $this->matrix();

        $run = $this->requestRun($trip);
        $version = $this->versionAfterWork($run);

        $attractions = $run->fresh()->input_snapshot['attractions'];
        $this->assertNotEmpty($attractions);
        foreach ($attractions as $place) {
            $this->assertTrue($place['provisional']);
            $this->assertSame([], $place['issues']);
            $this->assertSame(0, $place['cost_minor']);
            $this->assertGreaterThan(0, $place['seconds']);
        }
        $stop = DB::table('itinerary_stops')->where('stop_type', 'attraction')->first();
        $this->assertNotNull($stop);
        $this->assertStringContainsString('Provisional', $stop->notes);
        $this->assertTrue((bool) DB::table('expense_estimates')->where('category', 'entrance_fee')->value('is_assumption'));
        $this->get(route('traveler.itineraries.show', [$trip, $version->id]))
            ->assertSee('Check before you go')->assertSee('Opening hours are unknown');
    }

    public function test_rejected_or_stale_attractions_are_never_used_provisionally(): void
    {
        $catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        foreach ($catalog['places'] as $i => $place) {
            $place->update($i === 0 ? ['readiness_status' => 'rejected'] : ['readiness_status' => 'needs_review', 'is_stale' => true]);
        }
        $trip = $this->createTrip($catalog, ['budget_amount' => '2000.00']);
        $this->matrix();

        $run = $this->requestRun($trip);
        $this->work();

        $this->assertSame([], $this->visitIds($this->version($run)));
        $this->assertSame(3, $run->diagnostics['coverage']['level']);
        $this->assertDatabaseMissing('itinerary_stops', ['stop_type' => 'attraction']);
    }

    public function test_changing_interests_changes_the_automatic_attraction_ranking(): void
    {
        $catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        $culture = $catalog['places'][0]->tags->first()->id;
        $nature = InterestTag::create(['name' => 'Fixture nature', 'slug' => 'fixture-nature', 'is_active' => true]);
        $catalog['places'][1]->tags()->sync([$nature->id => ['weight' => 1]]);
        $cultureTrip = $this->createTrip($catalog, ['budget_amount' => '2000', 'interests' => [['tag_id' => $culture, 'weight' => 1]]]);
        $natureTrip = $this->createTrip($catalog, ['budget_amount' => '2000', 'interests' => [['tag_id' => $nature->id, 'weight' => 1]]]);
        $inputs = app(ItineraryInput::class);
        $ranker = app(AttractionRanker::class);

        $cultureInput = $inputs->capture($cultureTrip);
        $natureInput = $inputs->capture($natureTrip);

        $this->assertSame('place-'.$catalog['places'][0]->id, $ranker->rank($cultureInput['attractions'], $cultureInput)['ranked'][0]['id']);
        $this->assertSame('place-'.$catalog['places'][1]->id, $ranker->rank($natureInput['attractions'], $natureInput)['ranked'][0]['id']);
        Http::assertNothingSent();
    }

    public function test_explore_add_and_manual_edit_create_inactive_proposals_until_explicit_activation(): void
    {
        [$trip] = $this->draft(['budget_amount' => '2000.00']);
        $this->matrix();
        $active = $this->versionAfterWork($this->requestRun($trip));
        $this->activate($trip, $active->id)->assertRedirect();
        $added = PlanningCatalogFixture::attraction('fixture-added');
        $head = GenerationRun::where('trip_id', $trip->id)->max('id');
        $date = '2026-12-10';
        $this->get(route('geographic.explore', ['trip_id' => $trip->id]))->assertOk()->assertSee('Add to date')
            ->assertSee('Back to trip overview')->assertSee('Open itinerary');
        $this->travel(1)->seconds();
        $this->post(route('traveler.itineraries.add', [$trip, $active->id]), [
            'input_revision' => $trip->input_revision, 'generation_head' => $head,
            'attraction_id' => $added->id, 'date' => $date,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $proposal = DB::table('itinerary_versions')->where('trip_id', $trip->id)->latest('id')->first();
        $this->assertSame('draft', $proposal->status);
        $this->assertSame('manual_edit', $proposal->version_reason);
        $this->assertDatabaseHas('itinerary_versions', ['id' => $active->id, 'status' => 'active']);
        $this->get(route('traveler.itineraries.show', [$trip, $proposal->id]))->assertOk()
            ->assertSee('Edit this itinerary')->assertSee('Optimize this day')->assertSee('Reorder '.$added->name.':');
        $orders = $this->orders($proposal);
        $this->assertContains('place-'.$added->id, $orders[$date]);
        $orders[$date] = array_reverse($orders[$date]);
        $this->travel(1)->seconds();
        $this->postJson(route('traveler.itineraries.edit', [$trip, $proposal->id]), [
            'input_revision' => $trip->input_revision, 'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id'),
            'orders' => $orders, 'removed' => [], 'locks' => [],
        ])->assertOk()->assertJsonStructure(['url', 'version_id']);
        $edited = DB::table('itinerary_versions')->where('trip_id', $trip->id)->latest('id')->first();
        $this->assertSame($orders, $this->orders($edited));
        $this->assertDatabaseHas('itinerary_versions', ['id' => $active->id, 'status' => 'active']);
        $this->activate($trip, $edited->id, $active->id)->assertRedirect();
        $this->get(route('traveler.itineraries.show', [$trip, $edited->id]))->assertOk()->assertSee('Active itinerary');
        $this->assertSame('active', DB::table('itinerary_versions')->find($edited->id)->status);
    }

    public function test_edit_rejects_stale_head_locked_time_and_mandatory_removal_without_partial_proposals(): void
    {
        [$trip, $catalog] = $this->draft(['budget_amount' => '2000.00']);
        $this->matrix();
        $version = $this->versionAfterWork($this->requestRun($trip));
        $orders = $this->orders($version);
        $head = GenerationRun::where('trip_id', $trip->id)->max('id');
        $base = ['input_revision' => $trip->input_revision, 'generation_head' => $head,
            'orders' => $orders, 'removed' => [], 'locks' => []];
        $museum = 'place-'.$catalog['places'][0]->id;
        $this->travel(1)->seconds();
        $this->postJson(route('traveler.itineraries.edit', [$trip, $version->id]),
            array_replace($base, ['locks' => [$museum => '08:00']]))->assertUnprocessable()->assertJsonValidationErrors('edits');
        $withoutMandatory = $orders;
        $withoutMandatory['2026-12-10'] = array_values(array_diff($withoutMandatory['2026-12-10'], [$museum]));
        $this->postJson(route('traveler.itineraries.edit', [$trip, $version->id]),
            array_replace($base, ['orders' => $withoutMandatory, 'removed' => [$museum]]))->assertUnprocessable()->assertJsonValidationErrors('edits');
        $this->postJson(route('traveler.itineraries.edit', [$trip, $version->id]),
            array_replace($base, ['generation_head' => $head + 1]))->assertConflict();
        $this->assertDatabaseCount('itinerary_versions', 1);
        $this->assertDatabaseCount('generation_runs', 1);
    }

    public function test_optimizing_day_preserves_visits_and_a_budget_violation_saves_nothing(): void
    {
        [$trip] = $this->draft();
        $this->matrix();
        $version = $this->versionAfterWork($this->requestRun($trip));
        $orders = $this->orders($version);
        $head = GenerationRun::where('trip_id', $trip->id)->max('id');
        $this->travel(1)->seconds();
        $this->postJson(route('traveler.itineraries.edit', [$trip, $version->id]), [
            'input_revision' => $trip->input_revision, 'generation_head' => $head, 'orders' => $orders,
            'removed' => [], 'locks' => [], 'optimize_date' => '2026-12-10',
        ])->assertOk();
        $optimized = DB::table('itinerary_versions')->where('trip_id', $trip->id)->latest('id')->first();
        $this->assertEqualsCanonicalizing($orders['2026-12-10'], $this->orders($optimized)['2026-12-10']);
        $expensive = PlanningCatalogFixture::attraction('fixture-expensive');
        $expensive->update(['entrance_fee' => '900.00']);
        $this->travel(1)->seconds();
        $this->post(route('traveler.itineraries.add', [$trip, $optimized->id]), [
            'input_revision' => $trip->input_revision, 'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id'),
            'attraction_id' => $expensive->id, 'date' => '2026-12-10',
        ])->assertSessionHasErrors('edits');
        $this->assertDatabaseCount('itinerary_versions', 2);
    }

    public function test_keyboard_equivalent_edit_can_move_across_days_remove_optional_and_lock_time(): void
    {
        [$trip, $catalog] = $this->draft(['end_date' => '2026-12-11', 'budget_amount' => '2000.00']);
        $this->matrix();
        $version = $this->versionAfterWork($this->requestRun($trip));
        $orders = $this->orders($version);
        $museum = 'place-'.$catalog['places'][0]->id;
        $garden = 'place-'.$catalog['places'][1]->id;
        $this->assertContains($museum, array_merge(...array_values($orders)));
        $this->assertContains($garden, array_merge(...array_values($orders)));
        foreach ($orders as &$ids) {
            $ids = array_values(array_diff($ids, [$museum, $garden]));
        }
        unset($ids);
        $orders['2026-12-11'][] = $museum;
        $this->travel(1)->seconds();
        $this->postJson(route('traveler.itineraries.edit', [$trip, $version->id]), [
            'input_revision' => $trip->input_revision, 'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id'),
            'orders' => $orders, 'removed' => [$garden], 'locks' => [$museum => '10:00'],
        ])->assertOk();
        $edited = DB::table('itinerary_versions')->where('trip_id', $trip->id)->latest('id')->first();
        $this->assertSame($orders, $this->orders($edited));
        $summary = json_decode($edited->algorithm_summary_json, true);
        $this->assertSame('10:00', $summary['locks'][$museum]);
        $this->assertDatabaseMissing('itinerary_stops', ['itinerary_day_id' => DB::table('itinerary_days')->where('itinerary_version_id', $edited->id)->first()->id,
            'attraction_id' => $catalog['places'][1]->id]);
        $trip->increment('input_revision');
        $this->postJson(route('traveler.itineraries.edit', [$trip, $edited->id]), [
            'input_revision' => $trip->input_revision - 1, 'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id'),
            'orders' => $orders, 'removed' => [], 'locks' => [],
        ])->assertConflict();
        $this->assertDatabaseCount('itinerary_versions', 2);
    }

    public function test_changing_visit_duration_and_day_start_reschedules_a_new_proposal(): void
    {
        [$trip] = $this->draft(['budget_amount' => '2000.00']);
        $this->matrix();
        $version = $this->versionAfterWork($this->requestRun($trip));
        $date = '2026-12-10';
        $orders = $this->orders($version);
        $first = $orders[$date][0];
        $source = json_decode($version->algorithm_summary_json, true);
        $visit = collect($source['timeline'][$date])->first(fn ($event) => $event['type'] === 'visit' && $event['id'] === $first);
        $minutes = intdiv($visit['end'] - $visit['start'], 60) + 15;

        $this->travel(1)->seconds();
        $this->postJson(route('traveler.itineraries.edit', [$trip, $version->id]), [
            'input_revision' => $trip->input_revision, 'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id'),
            'orders' => $orders, 'removed' => [], 'locks' => [],
            'durations' => [$first => $minutes], 'day_starts' => [$date => '08:10'],
        ])->assertOk();
        $edited = DB::table('itinerary_versions')->where('trip_id', $trip->id)->latest('id')->first();
        $this->assertSame('draft', $edited->status);
        $this->assertSame('08:10', DB::table('itinerary_days')->where('itinerary_version_id', $edited->id)->value('start_time'));
        $summary = json_decode($edited->algorithm_summary_json, true);
        $this->assertSame($minutes, $summary['visit_durations'][$first]);
        $newVisit = collect($summary['timeline'][$date])->first(fn ($event) => $event['type'] === 'visit' && $event['id'] === $first);
        $this->assertSame($minutes * 60, $newVisit['end'] - $newVisit['start']);
        $this->assertSame($orders, $this->orders($edited));
        $this->assertDatabaseHas('itinerary_versions', ['id' => $version->id, 'status' => 'draft']);
    }

    public function test_walking_proposal_uses_labelled_estimates_without_osrm_geometry(): void
    {
        [$trip] = $this->draft(['budget_amount' => '2000.00']);
        $this->seed(RoadTransportModeSeeder::class);
        $walking = TransportMode::where('mode_code', 'walking')->firstOrFail();
        $trip->transportModes()->sync([$walking->id]);
        $trip->increment('input_revision');
        $trip->refresh();

        $run = $this->requestRun($trip);
        $this->work();
        $version = $this->version($run);
        $this->assertSame('draft', $version->status);
        $this->assertDatabaseHas('itinerary_route_segments', ['itinerary_version_id' => $version->id,
            'route_status' => 'estimated', 'routing_provider' => 'distance_estimate', 'routing_profile' => 'walking']);
        $this->assertSame(0, DB::table('expense_estimates')->where('itinerary_version_id', $version->id)
            ->whereIn('category', ['local_transport', 'intercity_transport'])->sum('total_cost'));
        $this->get(route('traveler.itineraries.show', [$trip, $version->id]))->assertOk()
            ->assertDontSee('route evidence')->assertSee('Travel estimate')->assertSee('or use the arrow keys')->assertDontSee('Visit minutes');
        Http::assertNothingSent();
    }

    public function test_manual_edit_rolls_back_run_version_and_children_if_proposal_write_fails(): void
    {
        [$trip] = $this->draft();
        $this->matrix();
        $version = $this->versionAfterWork($this->requestRun($trip));
        $before = collect(['generation_runs', 'itinerary_versions', 'itinerary_days', 'itinerary_stops',
            'itinerary_route_segments', 'expense_estimates', 'algorithm_runs'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
        $this->travel(1)->seconds();
        DB::unprepared("CREATE TEMP TRIGGER break_manual_proposal BEFORE INSERT ON algorithm_runs BEGIN SELECT RAISE(ABORT, 'fixture write failure'); END");
        try {
            $this->postJson(route('traveler.itineraries.edit', [$trip, $version->id]), [
                'input_revision' => $trip->input_revision, 'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id'),
                'orders' => $this->orders($version), 'removed' => [], 'locks' => [],
            ])->assertServerError();
        } finally {
            DB::unprepared('DROP TRIGGER break_manual_proposal');
        }
        foreach ($before as $table => $count) {
            $this->assertSame($count, DB::table($table)->count(), $table);
        }
    }

    private function orders(object $version): array
    {
        $summary = json_decode($version->algorithm_summary_json, true);

        return collect($summary['timeline'])->map(fn ($events) => array_values(array_map(
            fn ($event) => $event['id'], array_filter($events, fn ($event) => $event['type'] === 'visit'))))->all();
    }

    private function draft(array $overrides = []): array
    {
        $catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        $trip = $this->createTrip($catalog, $overrides);
        $this->putJson(route('traveler.trips.stops', $trip), ['input_revision' => 1, 'stops' => ItineraryFixture::stops($catalog)])->assertOk();

        return [$trip->refresh(), $catalog];
    }

    private function createTrip(array $catalog, array $overrides): Trip
    {
        $this->post(route('traveler.trips.store'), ItineraryFixture::draft($catalog, $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return Trip::latest('id')->firstOrFail();
    }

    private function requestRun(Trip $trip, ?string $key = null): GenerationRun
    {
        $key ??= (string) Str::uuid();
        $data = $this->submission($trip, $key) + ['generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id')];
        $response = $this->post(route('traveler.itineraries.store', $trip), $data)->assertRedirect()->assertSessionHasNoErrors();
        $run = GenerationRun::where('idempotency_key', $key)->first();
        $this->assertNotNull($run);
        $response->assertRedirect(route('traveler.itineraries.run', [$trip, $run]));

        return $run;
    }

    private function submission(Trip $trip, string $key): array
    {
        return ['input_revision' => $trip->input_revision, 'idempotency_key' => $key];
    }

    private function activate(Trip $trip, int $version, ?int $prior = null)
    {
        return $this->post(route('traveler.itineraries.activate', [$trip, $version]), [
            'input_revision' => $trip->input_revision, 'expected_active' => $prior,
        ]);
    }

    private function changeStops(Trip $trip, array $catalog, bool $restore = false): void
    {
        $choices = ItineraryFixture::stops($catalog);
        $this->putJson(route('traveler.trips.stops', $trip), [
            'input_revision' => $trip->input_revision, 'stops' => $restore ? $choices : [$choices[0]],
        ])->assertOk();
        $trip->refresh();
    }

    private function work(): void
    {
        $job = Queue::connection('itineraries')->pop();
        $this->assertNotNull($job);
        $job->fire();
    }

    private function versionAfterWork(GenerationRun $run): object
    {
        $this->work();

        return $this->version($run);
    }

    /** @return list<string> */
    private function visitIds(object $version): array
    {
        $timeline = json_decode($version->algorithm_summary_json, true)['timeline'];

        return collect($timeline)->flatten(1)->where('type', 'visit')->pluck('id')->values()->all();
    }

    private function version(GenerationRun $run): object
    {
        $run->refresh();
        $this->assertSame('completed', $run->status, json_encode($run->diagnostics));

        return DB::table('itinerary_versions')->find($run->result_version_id);
    }

    private function matrix(bool $unreachable = false): void
    {
        Cache::flush();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([self::MATRIX => function (Request $request) use ($unreachable) {
            $points = explode(';', urldecode(basename(parse_url($request->url(), PHP_URL_PATH))));

            return Http::response(ItineraryFixture::matrix(count($points), $unreachable));
        }]);
    }
}
