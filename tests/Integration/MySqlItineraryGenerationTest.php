<?php

namespace Tests\Integration;

use App\Models\GenerationRun;
use App\Models\Trip;
use App\Models\User;
use App\Services\Planning\ItineraryGenerationRuns;
use App\Services\Planning\ItineraryGenerator;
use App\Services\TripDraftService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PDO;
use Symfony\Component\Process\Process;
use Tests\Support\ItineraryFixture;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

class MySqlItineraryGenerationTest extends TestCase
{
    public function test_mysql_serializes_run_requests_worker_claims_and_competing_activation(): void
    {
        $schema = $this->isolateDatabase();
        $catalog = ItineraryFixture::catalog();
        $actor = ItineraryFixture::traveler();
        $drafts = app(TripDraftService::class);
        $trip = $drafts->create($actor, ItineraryFixture::draft($catalog, $this->dates()));
        $trip = $drafts->stops($actor, $trip, ['input_revision' => 1, 'stops' => ItineraryFixture::stops($catalog)]);
        config(['geographic.providers.osrm.url' => 'https://mysql-itinerary.example',
            'geographic.providers.osrm.interval' => 0, 'geographic.retries' => 0]);
        Http::preventStrayRequests();
        Http::fake(['https://mysql-itinerary.example/table/v1/driving/*' => function (Request $request) {
            $this->assertSame(0, DB::transactionLevel());
            $points = explode(';', urldecode(basename(parse_url($request->url(), PHP_URL_PATH))));

            return Http::response(ItineraryFixture::matrix(count($points)));
        }]);
        $responses = $this->compete($schema, 'request', $actor, $trip, [(string) Str::uuid(), (string) Str::uuid()]);
        $this->assertSame($responses[0]['result'], $responses[1]['result']);
        $this->assertDatabaseCount('generation_runs', 1);
        $this->assertDatabaseCount('jobs', 1);
        $run = GenerationRun::firstOrFail();
        $responses = $this->compete($schema, 'claim', $actor, $trip, [$run->id, $run->id]);
        $tokens = array_filter(array_column($responses, 'result'));
        $this->assertCount(1, $tokens);
        $firstClaim = $run->fresh();
        $this->assertSame(current($tokens), $firstClaim->attempt_token);
        $runs = app(ItineraryGenerationRuns::class);
        $generator = app(ItineraryGenerator::class);
        $runs->complete($firstClaim, $generator->generate($firstClaim->input_snapshot));
        $first = $run->fresh()->result_version_id;
        $this->assertNotNull($first);
        $runs->activate($actor, $trip, $first, $trip->input_revision, null);

        $competing = [];
        foreach (['80.00', '60.00'] as $fee) {
            $catalog['places'][0]->update(['entrance_fee' => $fee]);
            $head = GenerationRun::max('id');
            $run = $runs->request($actor, $trip, $trip->input_revision, (string) Str::uuid(), $head);
            $claim = $runs->claim($trip->id, $run->id);
            $runs->complete($claim, $generator->generate($claim->input_snapshot));
            $competing[] = $run->fresh()->result_version_id;
        }
        $this->assertNotContains(null, $competing);
        $responses = $this->compete($schema, 'activate', $actor, $trip, $competing, $first);
        $statuses = array_column($responses, 'status');
        sort($statuses);
        $this->assertSame([200, 409], $statuses);
        $this->assertDatabaseHas('itinerary_versions', ['id' => $first, 'status' => 'superseded']);
        $active = DB::table('itinerary_versions')->where('status', 'active')->pluck('id')->all();
        $this->assertCount(1, $active);
        $this->assertContains($active[0], $competing);
        $loser = current(array_diff($competing, $active));
        try {
            DB::table('itinerary_versions')->where('id', $loser)->update(['status' => 'active']);
            $this->fail('MySQL allowed a second active version.');
        } catch (QueryException $exception) {
            $this->assertSame(1062, (int) $exception->errorInfo[1]);
        }

        $responses = $this->compete($schema, 'activate', $actor, $trip, [$loser, $loser], $active[0], function () use ($drafts, $actor, $trip, $catalog) {
            $drafts->stops($actor, $trip, ['input_revision' => $trip->input_revision, 'stops' => [ItineraryFixture::stops($catalog)[0]]]);
        });
        $this->assertSame([409, 409], array_column($responses, 'status'));
        $this->assertDatabaseHas('itinerary_versions', ['id' => $active[0], 'status' => 'active']);
        $drafts->archive($actor, $trip, $trip->fresh()->input_revision);
        $this->actingAs($actor)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');
        $this->assertDatabaseMissing('users', ['id' => $actor->id]);
        $this->assertDatabaseMissing('trips', ['id' => $trip->id]);
        $this->assertDatabaseCount('generation_runs', 0);
        $this->assertDatabaseCount('itinerary_versions', 0);
    }

    public function test_mysql_manual_edit_writes_a_draft_without_replacing_the_active_version(): void
    {
        $this->isolateDatabase();
        $catalog = ItineraryFixture::catalog();
        $actor = ItineraryFixture::traveler();
        $drafts = app(TripDraftService::class);
        $trip = $drafts->create($actor, ItineraryFixture::draft($catalog, ['budget_amount' => '2000.00'] + $this->dates()));
        $trip = $drafts->stops($actor, $trip, ['input_revision' => 1, 'stops' => ItineraryFixture::stops($catalog)]);
        config(['geographic.providers.osrm.url' => 'https://mysql-edit.example',
            'geographic.providers.osrm.interval' => 0, 'geographic.retries' => 0]);
        Http::preventStrayRequests();
        Http::fake(['https://mysql-edit.example/table/v1/driving/*' => function (Request $request) {
            $this->assertSame(0, DB::transactionLevel());
            $points = explode(';', urldecode(basename(parse_url($request->url(), PHP_URL_PATH))));

            return Http::response(ItineraryFixture::matrix(count($points)));
        }]);
        $runs = app(ItineraryGenerationRuns::class);
        $run = $runs->request($actor, $trip, $trip->input_revision, (string) Str::uuid(), null);
        $claim = $runs->claim($trip->id, $run->id);
        $runs->complete($claim, app(ItineraryGenerator::class)->generate($claim->input_snapshot));
        $active = $run->fresh()->result_version_id;
        $runs->activate($actor, $trip, $active, $trip->input_revision, null);
        $added = PlanningCatalogFixture::attraction('mysql-edit-added');
        Cache::flush();
        $proposal = $runs->edit($actor, $trip, $active, $trip->input_revision, $run->id,
            null, [], [], null, $added->id, $this->dates()['start_date']);

        $this->assertDatabaseHas('itinerary_versions', ['id' => $active, 'status' => 'active']);
        $this->assertDatabaseHas('itinerary_versions', ['id' => $proposal, 'status' => 'draft', 'version_reason' => 'manual_edit']);
        $this->assertDatabaseHas('generation_runs', ['result_version_id' => $proposal, 'status' => 'completed']);
        $this->assertDatabaseHas('itinerary_stops', ['attraction_id' => $added->id]);
        $runs->activate($actor, $trip, $proposal, $trip->input_revision, $active);
        $this->assertDatabaseHas('itinerary_versions', ['id' => $proposal, 'status' => 'active']);
        $this->assertDatabaseHas('itinerary_versions', ['id' => $active, 'status' => 'superseded']);
    }

    /** The worker processes use the real clock, so the trip has to be ahead of it. */
    private function dates(): array
    {
        return array_fill_keys(['start_date', 'end_date'], now()->addDays(14)->toDateString());
    }

    private function isolateDatabase(): string
    {
        $this->assertTrue(app()->environment('testing'));
        $mysql = config('database.connections.mysql');
        $this->assertEmpty($mysql['url']);
        $this->assertContains($mysql['host'], ['127.0.0.1', 'localhost', '::1']);
        $server = new PDO("mysql:host={$mysql['host']};port={$mysql['port']};charset=utf8mb4", $mysql['username'], $mysql['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $schema = 'smart_trip_planner_planning_test_'.bin2hex(random_bytes(6));
        $this->assertNotSame($mysql['database'], $schema);
        $server->exec("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        config(['database.connections.itinerary_mysql' => array_replace($mysql, ['database' => $schema]), 'database.default' => 'itinerary_mysql']);
        $this->assertSame($schema, DB::scalar('SELECT DATABASE()'));
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'itinerary_mysql', '--force' => true]), Artisan::output());

        return $schema;
    }

    private function compete(string $schema, string $action, User $actor, Trip $trip, array $targets, ?int $head = null, ?callable $beforeRelease = null): array
    {
        $workers = array_map(fn ($target) => new Process([
            PHP_BINARY, base_path('tests/Fixtures/itinerary-concurrency-worker.php'), $schema, $action,
            (string) $actor->id, (string) $trip->id, (string) $target, (string) $head,
        ], base_path(), ['APP_ENV' => 'testing'], timeout: 25), $targets);
        DB::beginTransaction();
        try {
            Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            $connections = [];
            foreach ($workers as $worker) {
                $worker->start();
            }
            foreach ($workers as $worker) {
                $worker->waitUntil(fn ($type, $output) => preg_match('/READY (\d+)/', $worker->getOutput()));
                $this->assertMatchesRegularExpression('/READY (\d+)/', $worker->getOutput(), $worker->getErrorOutput());
                preg_match('/READY (\d+)/', $worker->getOutput(), $match);
                $connections[] = (int) $match[1];
            }
            $deadline = microtime(true) + 10;
            do {
                $waiting = DB::scalar('SELECT COUNT(DISTINCT threads.PROCESSLIST_ID)
                    FROM performance_schema.data_lock_waits waits
                    JOIN performance_schema.threads threads ON threads.THREAD_ID = waits.REQUESTING_THREAD_ID
                    WHERE threads.PROCESSLIST_ID IN (?, ?)', $connections);
                if ((int) $waiting === 2) {
                    break;
                }
                usleep(30_000);
            } while (microtime(true) < $deadline);
            $this->assertSame(2, (int) $waiting, "Both {$action} contenders must reach the MySQL row lock before release.");
            if ($beforeRelease !== null) {
                $beforeRelease();
            }
        } finally {
            DB::commit();
        }

        return array_map(function (Process $worker) {
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
            $lines = preg_split('/\R/', trim($worker->getOutput()));

            return json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
        }, $workers);
    }
}
