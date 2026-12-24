<?php

namespace Tests\Feature;

use App\Jobs\GenerateItinerary;
use App\Models\GenerationRun;
use App\Models\Trip;
use App\Services\Planning\ItineraryGenerationRuns;
use App\Services\Planning\ItineraryGenerator;
use App\Services\Planning\PlannerWorker;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\ItineraryFixture;
use Tests\TestCase;

/** The life of one itinerary request, from the button to a result, with everything that can go wrong on the way. */
class ItineraryQueueReliabilityTest extends TestCase
{
    use RefreshDatabase;

    /** Runs in the middle of planning, when the road service is asked. */
    private ?Closure $during = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->startOfMinute());
        config(['geographic.providers.osrm.url' => 'https://queue.example', 'geographic.providers.osrm.interval' => 0, 'geographic.retries' => 0]);
        Http::preventStrayRequests();
        Sleep::fake(syncWithCarbon: true);
        Http::fake(['https://queue.example/table/v1/driving/*' => function (Request $request) {
            if ($this->during !== null) {
                ($this->during)();
            }

            return Http::response(ItineraryFixture::matrix(count(explode(';', urldecode(basename(parse_url($request->url(), PHP_URL_PATH)))))));
        }]);
    }

    public function test_a_request_is_queued_with_its_job_and_a_worker_completes_it(): void
    {
        $trip = $this->trip();
        $run = $this->request($trip);

        $this->assertSame(['queued', $trip->id, ItineraryGenerator::REVISION], [$run->status, $run->trip_id, $run->algorithm_version]);
        $this->assertNotNull($run->queued_at);
        $this->assertDatabaseHas('jobs', ['id' => $run->job_id, 'queue' => 'itineraries']);
        $seen = null;
        $this->during = function () use ($run, &$seen) {
            $seen = $run->fresh();
        };
        $this->worker();

        $this->assertSame(['processing', 'planning_routes'], [$seen->status, $seen->stage]);
        $this->assertNotNull($seen->heartbeat_at);
        $run->refresh();
        $this->assertSame(['completed', null, 1], [$run->status, $run->failure_reason, $run->attempts]);
        $this->assertNotNull($run->started_at);
        $this->assertNotNull($run->finished_at);
        $this->assertDatabaseCount('jobs', 0);
        $this->getJson($this->url($run))->assertJson(['status' => 'completed', 'stage' => null, 'notice' => null, 'stalled' => false, 'finished' => true,
            'current' => true, 'message' => null, 'url' => route('traveler.itineraries.show', [$run->trip_id, $run->result_version_id])]);
    }

    public function test_without_a_worker_the_traveller_is_told_and_the_request_waits(): void
    {
        $run = $this->request($this->trip());
        $this->getJson($this->url($run))->assertJsonPath('notice', null);
        $this->travel(40)->seconds();

        $this->getJson($this->url($run))->assertJsonPath('status', 'queued')->assertJsonPath('finished', false)
            ->assertJsonPath('notice', fn ($notice) => str_contains($notice, 'the planner is not running'));
        // There is no waiting page: the address leads to the trip, which shows progress over itself.
        $this->get($this->url($run))->assertRedirect(route('traveler.trips.show', $run->trip_id).'#trip-itinerary');
        $this->get(route('traveler.trips.show', $run->trip_id))->assertOk()->assertSee('data-generation-show', false)
            ->assertSee($this->url($run), false)->assertDontSee('the planner is not running');

        // The worker is back: the same request completes without another click.
        $this->travel(5)->minutes();
        $this->worker();
        $this->assertSame('completed', $run->fresh()->status);
    }

    public function test_a_busy_worker_is_not_reported_as_missing(): void
    {
        $run = $this->request($this->trip());
        $this->travel(40)->seconds();
        app(PlannerWorker::class)->seen();

        $this->getJson($this->url($run))->assertJsonPath('notice', fn ($notice) => str_contains($notice, 'busy'));
    }

    public function test_a_request_that_nothing_picks_up_fails_visibly_and_can_be_retried_with_its_inputs(): void
    {
        $trip = $this->trip();
        $before = $trip->only(['title', 'start_date', 'end_date', 'budget_amount', 'destination_id', 'input_revision']);
        $run = $this->request($trip);
        $this->travel(config('planner.queue.queue_deadline') + 1)->seconds();

        $this->getJson($this->url($run))->assertJsonPath('status', 'failed')->assertJsonPath('finished', true);
        $run->refresh();
        $this->assertSame('queue_timeout', $run->failure_reason);
        $this->assertNotNull($run->failed_at);
        $this->get($this->url($run))->assertSee('The planner was not running')->assertSee('Your trip is saved');

        $retry = $this->request($trip);
        $this->assertNotSame($run->id, $retry->id);
        $this->worker();
        $this->worker();
        $this->assertSame(['failed', 'completed'], [$run->fresh()->status, $retry->fresh()->status]);
        $this->assertEquals($before, $trip->fresh()->only(array_keys($before)));
        $this->assertDatabaseCount('itinerary_versions', 1);
    }

    public function test_an_exception_fails_the_run_with_a_logged_reason_and_no_partial_itinerary(): void
    {
        Exceptions::fake();
        $run = $this->request($this->trip());
        $this->breakSaving($run);
        $this->worker();

        $run->refresh();
        $this->assertSame(['failed', 'generation_error'], [$run->status, $run->failure_reason]);
        Exceptions::assertReported(fn (QueryException $exception) => str_contains($exception->getMessage(), 'Broken on purpose'));
        $this->assertDatabaseCount('itinerary_versions', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->get($this->url($run))->assertSee('Try generation again')->assertDontSee('Broken on purpose');
    }

    public function test_a_run_over_its_time_limit_is_stopped(): void
    {
        $run = $this->request($this->trip());
        $this->during = fn () => $this->travel(config('planner.queue.timeout') + 1)->seconds();
        $this->worker();

        $this->assertSame(['failed', 'generation_timeout'], [$run->fresh()->status, $run->fresh()->failure_reason]);
        $this->assertDatabaseCount('itinerary_versions', 0);
    }

    public function test_a_job_killed_at_its_timeout_reports_through_the_failed_hook(): void
    {
        $run = $this->request($this->trip());
        app(ItineraryGenerationRuns::class)->claim($run->trip_id, $run->id);
        $this->travel(config('planner.queue.lease') + 1)->seconds();
        (new GenerateItinerary($run->trip_id, $run->id))->failed(new RuntimeException('has timed out'));

        $this->assertSame(['failed', 'attempts_exhausted'], [$run->fresh()->status, $run->fresh()->failure_reason]);
    }

    public function test_a_worker_that_stops_mid_run_is_replaced_and_its_late_result_ignored(): void
    {
        $trip = $this->trip();
        $run = $this->request($trip);
        $runs = app(ItineraryGenerationRuns::class);
        $lost = $runs->claim($trip->id, $run->id);
        DB::table('jobs')->delete();

        // Still inside its lease: nobody interferes.
        $this->travel(config('planner.queue.lease') - 1)->seconds();
        $this->getJson($this->url($run))->assertJsonPath('status', 'processing');
        $this->assertDatabaseCount('jobs', 0);

        $this->travel(2)->seconds();
        $this->artisan('itineraries:recover')->assertSuccessful();
        $this->assertSame('queued', $run->fresh()->status);
        $this->worker();
        $this->assertSame(['completed', 2], [$run->fresh()->status, $run->fresh()->attempts]);

        $runs->complete($lost, ['status' => 'failed', 'diagnostics' => ['reasons' => [['code' => 'late']]]]);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertDatabaseCount('itinerary_versions', 1);
    }

    public function test_workers_that_keep_stopping_end_in_a_failure_not_a_loop(): void
    {
        $trip = $this->trip();
        $run = $this->request($trip);
        for ($crash = 1; $crash <= ItineraryGenerationRuns::MAX_ATTEMPTS + 2; $crash++) {
            app(ItineraryGenerationRuns::class)->claim($trip->id, $run->id);
            DB::table('jobs')->delete();
            $this->travel(config('planner.queue.lease') + 1)->seconds();
            $this->artisan('itineraries:recover');
        }

        $this->assertSame(['failed', 'attempts_exhausted', 3], [$run->fresh()->status, $run->fresh()->failure_reason, $run->fresh()->attempts]);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_a_lost_job_is_replaced_once(): void
    {
        $run = $this->request($this->trip());
        DB::table('jobs')->delete();
        $this->travel(config('planner.queue.lost_job_after') + 1)->seconds();

        $this->getJson($this->url($run))->assertJsonPath('status', 'queued');
        $this->getJson($this->url($run));
        $this->artisan('itineraries:recover');
        $this->assertDatabaseCount('jobs', 1);
        $this->worker();
        $this->assertSame('completed', $run->fresh()->status);
    }

    public function test_refreshing_and_submitting_again_keep_one_run_and_one_job(): void
    {
        $trip = $this->trip();
        $run = $this->request($trip);
        foreach (range(1, 3) as $ignored) {
            $this->get($this->url($run))->assertRedirect(route('traveler.trips.show', $trip).'#trip-itinerary');
            $this->assertSame($run->id, $this->request($trip)->id);
        }

        $this->assertDatabaseCount('generation_runs', 1);
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_only_one_of_two_workers_can_take_a_run(): void
    {
        $run = $this->request($this->trip());
        $runs = app(ItineraryGenerationRuns::class);

        $this->assertNotNull($runs->claim($run->trip_id, $run->id));
        $this->assertNull($runs->claim($run->trip_id, $run->id));
        $this->assertSame(1, $run->fresh()->attempts);
    }

    public function test_requests_for_two_trips_do_not_affect_each_other(): void
    {
        $catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        [$first, $second] = [$this->request($this->trip($catalog)), $this->request($this->trip($catalog))];
        $this->breakSaving($first);
        Exceptions::fake();
        $this->worker();

        $this->assertSame(['failed', 'completed'], [$first->fresh()->status, $second->fresh()->status]);
        $this->getJson($this->url($second))->assertJsonPath('status', 'completed');
    }

    public function test_a_waiting_run_can_be_cancelled_and_its_job_then_does_nothing(): void
    {
        $run = $this->request($this->trip());
        $this->post(route('traveler.itineraries.cancel', [$run->trip_id, $run]))->assertRedirect($this->url($run));
        $this->worker();

        $this->assertSame(['cancelled', 0], [$run->fresh()->status, $run->fresh()->attempts]);
        $this->get($this->url($run))->assertSee('You cancelled this request');
        Http::assertNothingSent();
    }

    public function test_cancelling_during_planning_discards_the_result(): void
    {
        $run = $this->request($this->trip());
        $this->during = fn () => $this->post(route('traveler.itineraries.cancel', [$run->trip_id, $run]));
        $this->worker();

        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertDatabaseCount('itinerary_versions', 0);
    }

    public function test_only_the_owner_can_see_or_cancel_a_run(): void
    {
        $run = $this->request($this->trip());
        $this->actingAs(ItineraryFixture::traveler());

        $this->getJson($this->url($run))->assertForbidden();
        $this->post(route('traveler.itineraries.cancel', [$run->trip_id, $run]))->assertForbidden();
        $this->assertSame('queued', $run->fresh()->status);
    }

    public function test_a_completed_itinerary_opens_again_without_new_work(): void
    {
        $run = $this->request($this->trip());
        $this->worker();
        $run->refresh();

        foreach ([$this->url($run), route('traveler.itineraries.show', [$run->trip_id, $run->result_version_id])] as $url) {
            $this->get($url)->assertOk()->assertSee('Fixture Museum (synthetic)')->assertDontSee('data-itinerary-progress', false);
        }
        $this->assertDatabaseCount('generation_runs', 1);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_a_request_starts_a_worker_only_when_allowed_and_none_is_running(): void
    {
        $worker = new class extends PlannerWorker
        {
            public int $started = 0;

            protected function start(): void
            {
                $this->started++;
            }
        };
        $this->app->instance(PlannerWorker::class, $worker);
        $catalog = ItineraryFixture::catalog();
        $this->actingAs(ItineraryFixture::traveler());
        config(['planner.worker.auto_start' => false]);
        $this->request($this->trip($catalog));
        $this->assertSame(0, $worker->started);

        config(['planner.worker.auto_start' => true]);
        $run = $this->request($this->trip($catalog));
        $this->request($this->trip($catalog));
        $this->assertSame(1, $worker->started, 'A worker that is still starting is not started twice.');

        $this->travel(20)->seconds();
        $this->getJson($this->url($run));
        $this->assertSame(2, $worker->started, 'One that never came up is tried again.');

        $worker->seen();
        $this->travel(20)->seconds();
        $this->getJson($this->url($run));
        $this->assertSame(2, $worker->started);
    }

    public function test_a_worker_that_cannot_start_leaves_the_request_queued(): void
    {
        $this->app->instance(PlannerWorker::class, new class extends PlannerWorker
        {
            protected function start(): void
            {
                throw new RuntimeException('Processes are disabled');
            }
        });
        config(['planner.worker.auto_start' => true]);

        $this->assertSame('queued', $this->request($this->trip())->status);
    }

    public function test_timeouts_are_ordered_so_that_no_run_is_worked_on_twice(): void
    {
        $this->assertLessThan(config('planner.queue.lease'), config('planner.queue.timeout'));
        $this->assertLessThan(config('queue.connections.itineraries.retry_after'), config('planner.queue.lease'));
        $this->assertSame('database', config('queue.connections.itineraries.driver'));
    }

    public function test_the_migration_converts_existing_runs_and_can_be_reversed(): void
    {
        $run = $this->request($this->trip());
        $migration = require database_path('migrations/2026_12_23_000005_track_itinerary_generation_state.php');
        $migration->down();
        $old = ['running' => [], 'succeeded' => [], 'failed' => ['reasons' => [['code' => 'revision_changed']]], 'infeasible' => ['reasons' => [['code' => 'catalog_evidence']]]];
        $row = (array) DB::table('generation_runs')->find($run->id);
        foreach ($old as $status => $diagnostics) {
            DB::table('generation_runs')->insert(['id' => null, 'status' => $status, 'diagnostics' => json_encode($diagnostics), 'idempotency_key' => (string) Str::uuid()] + $row);
        }
        $migration->up();

        $after = DB::table('generation_runs')->orderBy('id')->get();
        $this->assertSame(['queued', 'processing', 'completed', 'failed', 'failed'], $after->pluck('status')->all());
        $this->assertSame([null, null, null, 'revision_changed', 'catalog_evidence'], $after->pluck('failure_reason')->all());
        $this->assertTrue(GenerationRun::latest('id')->first()->isInfeasible());
        $this->assertNotNull($after[0]->queued_at);

        $migration->down();
        $this->assertSame(['queued', ...array_keys($old)], DB::table('generation_runs')->orderBy('id')->pluck('status')->all());
        $migration->up();
    }

    private function trip(?array $catalog = null): Trip
    {
        if ($catalog === null) {
            $catalog = ItineraryFixture::catalog();
            $this->actingAs(ItineraryFixture::traveler());
        }
        $this->post(route('traveler.trips.store'), ItineraryFixture::draft($catalog))->assertRedirect()->assertSessionHasNoErrors();

        return Trip::latest('id')->firstOrFail();
    }

    private function request(Trip $trip): GenerationRun
    {
        $this->post(route('traveler.itineraries.store', $trip), ['input_revision' => $trip->input_revision, 'idempotency_key' => (string) Str::uuid(),
            'generation_head' => GenerationRun::where('trip_id', $trip->id)->max('id')])->assertRedirect()->assertSessionHasNoErrors();

        return GenerationRun::where('trip_id', $trip->id)->latest('id')->firstOrFail();
    }

    private function breakSaving(GenerationRun $run): void
    {
        DB::unprepared("CREATE TRIGGER break_saving BEFORE INSERT ON itinerary_days
            WHEN (SELECT trip_id FROM itinerary_versions WHERE id = NEW.itinerary_version_id) = {$run->trip_id}
            BEGIN SELECT RAISE(ABORT, 'Broken on purpose'); END");
    }

    private function url(GenerationRun $run): string
    {
        return route('traveler.itineraries.run', [$run->trip_id, $run->id]);
    }

    /** The command a real worker runs, until its queue is empty. */
    private function worker(): void
    {
        Cache::forget('illuminate:queue:restart');
        Artisan::call('queue:work', ['connection' => 'itineraries', '--stop-when-empty' => true, '--sleep' => 0]);
    }
}
