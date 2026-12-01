<?php

namespace Tests\Feature;

use App\Jobs\ImportOsmPlacesJob;
use App\Models\Attraction;
use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Models\User;
use App\Services\Geographic\GeographicException;
use App\Services\Geographic\OpenStreetMapImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OsmImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_import_persists_real_fields_without_inventing_prices_ratings_or_hours(): void
    {
        $this->fakeOverpass([$this->element(101), $this->element(102, ['tourism' => 'museum'], 'way'), $this->element(103, ['tourism' => 'museum'], 'relation')]);
        $destination = $this->destination();

        $run = app(OpenStreetMapImportService::class)->start($this->scope($destination), null, false);

        $this->assertSame('succeeded', $run->status);
        $this->assertSame(3, $run->counters['created']);
        $this->assertDatabaseCount('attractions', 3);
        $this->assertDatabaseHas('attractions', ['osm_type' => 'node', 'osm_id' => 101, 'destination_id' => $destination->id, 'coordinate_source' => 'osm_node', 'entrance_fee' => null, 'quality_score' => null, 'opening_hours' => null]);
        $this->assertDatabaseHas('attractions', ['osm_type' => 'way', 'osm_id' => 102, 'coordinate_source' => 'osm_center']);
        $this->assertDatabaseHas('attractions', ['osm_type' => 'relation', 'osm_id' => 103, 'coordinate_source' => 'osm_center']);
        $this->assertSame('Museum 101', Attraction::where('osm_id', 101)->firstOrFail()->osm_tags['name']);
        Http::assertSentCount(1);
    }

    public function test_repeat_imports_use_osm_identity_and_preserve_record_ids_and_saved_places(): void
    {
        $this->fakeOverpass([$this->element(101), $this->element(102)]);
        $destination = $this->destination();
        $imports = app(OpenStreetMapImportService::class);
        $imports->start($this->scope($destination), null, false);
        $ids = Attraction::orderBy('id')->pluck('id')->all();
        $user = User::factory()->create();
        $user->savedPlaces()->attach($ids[0]);

        $run = $imports->start($this->scope($destination), null, false);

        $this->assertSame(0, $run->counters['created']);
        $this->assertSame(2, $run->counters['updated']);
        $this->assertSame($ids, Attraction::orderBy('id')->pluck('id')->all());
        $this->assertDatabaseHas('saved_places', ['user_id' => $user->id, 'attraction_id' => $ids[0]]);
        Http::assertSentCount(1);
    }

    public function test_sync_preserves_curated_values_and_missing_external_fields_but_refreshes_snapshots(): void
    {
        $this->providers();
        Http::fake(['https://overpass.example.test/api' => Http::sequence()
            ->push(['elements' => [$this->element(101, ['phone' => '+977-111', 'opening_hours' => 'Mo-Fr 09:00-17:00'])]])
            ->push(['elements' => [$this->element(101, ['name' => 'Provider renamed', 'phone' => '', 'opening_hours' => ''])]])]);
        $destination = $this->destination();
        $imports = app(OpenStreetMapImportService::class);
        $imports->start($this->scope($destination), null, false);
        $place = Attraction::firstOrFail();
        $place->update(['name' => 'Administrator name', 'description' => 'Reviewed description', 'entrance_fee' => '125.50', 'estimated_visit_minutes' => 45, 'quality_score' => '88.00', 'curated_fields' => ['name']]);
        Cache::flush();

        $run = $imports->start($this->scope($destination) + ['operation' => 'sync'], null, false);

        $place->refresh();
        $this->assertSame('Administrator name', $place->name);
        $this->assertSame('Reviewed description', $place->description);
        $this->assertSame('125.50', $place->entrance_fee);
        $this->assertSame(45, $place->estimated_visit_minutes);
        $this->assertSame('88.00', $place->quality_score);
        $this->assertSame('+977-111', $place->phone);
        $this->assertSame('Mo-Fr 09:00-17:00', $place->opening_hours);
        $this->assertSame('Provider renamed', $place->osm_snapshot['name']);
        $this->assertSame(1, $run->counters['protected']);
        Http::assertSentCount(2);
    }

    public function test_legacy_verified_places_are_conservatively_protected_and_not_reparented(): void
    {
        $this->fakeOverpass([$this->element(101, ['name' => 'Provider name'])]);
        $originalDestination = $this->destination();
        $otherDestination = Destination::create(['name' => 'Second region', 'slug' => 'second-region', 'destination_type' => 'city', 'latitude' => 27.7, 'longitude' => 85.3]);
        $place = Attraction::create(['destination_id' => $originalDestination->id, 'name' => 'Legacy verified', 'slug' => 'legacy', 'place_type' => 'temple', 'latitude' => 27.71, 'longitude' => 85.31, 'osm_type' => 'node', 'osm_id' => 101, 'verification_status' => 'verified', 'last_verified_at' => '2026-11-01', 'is_active' => false]);

        $run = app(OpenStreetMapImportService::class)->start($this->scope($otherDestination), null, false);

        $place->refresh();
        $this->assertSame('Legacy verified', $place->name);
        $this->assertSame($originalDestination->id, $place->destination_id);
        $this->assertSame('27.7100000', $place->latitude);
        $this->assertFalse($place->is_active);
        $this->assertContains('name', $place->curated_fields);
        $this->assertSame('Provider name', $place->osm_snapshot['name']);
        $this->assertSame('succeeded', $run->status);
        Http::assertSentCount(1);
    }

    public function test_a_missing_external_value_does_not_turn_an_imported_value_into_curated_data(): void
    {
        $this->providers();
        Http::fake(['https://overpass.example.test/api' => Http::sequence()
            ->push(['elements' => [$this->element(101, ['phone' => '123'])]])
            ->push(['elements' => [$this->element(101)]])
            ->push(['elements' => [$this->element(101, ['phone' => '456'])]])]);
        $destination = $this->destination();
        $imports = app(OpenStreetMapImportService::class);
        $scope = $this->scope($destination);
        $imports->start($scope, null, false);
        Cache::flush();
        $imports->start($scope, null, false);
        $this->assertSame('123', Attraction::firstOrFail()->phone);
        Cache::flush();

        $imports->start($scope, null, false);

        $place = Attraction::firstOrFail();
        $this->assertSame('456', $place->phone);
        $this->assertNotContains('phone', $place->curated_fields);
        Http::assertSentCount(3);
    }

    public function test_dry_run_writes_no_places_categories_destinations_runs_or_jobs(): void
    {
        $this->fakeOverpass([$this->element(101)]);
        Queue::fake([ImportOsmPlacesJob::class]);
        $destination = $this->destination();

        $this->artisan('osm:import', ['--destination' => $destination->id, '--lat' => 27.7, '--lng' => 85.3, '--radius' => 1000, '--category' => ['museums'], '--dry-run' => true])->assertSuccessful();

        $this->assertDatabaseCount('destinations', 1);
        $this->assertDatabaseCount('attractions', 0);
        $this->assertDatabaseCount('attraction_categories', 0);
        $this->assertDatabaseCount('osm_import_runs', 0);
        Queue::assertNothingPushed();
        Http::assertSentCount(1);
    }

    public function test_queued_import_dispatches_one_job_and_duplicate_start_returns_the_existing_run(): void
    {
        Http::preventStrayRequests();
        Queue::fake([ImportOsmPlacesJob::class]);
        $destination = $this->destination();
        $scope = $this->scope($destination);
        $imports = app(OpenStreetMapImportService::class);

        $first = $imports->start($scope);
        $second = $imports->start($scope);

        $this->assertSame($first->id, $second->id);
        $this->assertSame('queued', $first->status);
        Queue::assertPushed(ImportOsmPlacesJob::class, fn ($job) => $job->runId === $first->id);
        Queue::assertPushed(ImportOsmPlacesJob::class, 1);
        Http::assertNothingSent();
    }

    public function test_invalid_and_duplicate_elements_are_counted_and_cannot_create_false_success(): void
    {
        $this->fakeOverpass([$this->element(101), $this->element(101), ['type' => 'node', 'id' => 102, 'lat' => 999, 'lon' => 85.3, 'tags' => ['tourism' => 'museum']]]);
        $destination = $this->destination();

        $run = app(OpenStreetMapImportService::class)->start($this->scope($destination), null, false);

        $this->assertSame('partial', $run->status);
        $this->assertSame(3, $run->counters['total']);
        $this->assertSame(1, $run->counters['created']);
        $this->assertSame(2, $run->counters['skipped']);
        $this->assertDatabaseCount('attractions', 1);
        Http::assertSentCount(1);
    }

    public function test_provider_failure_records_a_failed_run_without_losing_existing_places(): void
    {
        $this->providers();
        Http::fake(['https://overpass.example.test/api' => Http::response(['remark' => 'runtime error: timeout'])]);
        $destination = $this->destination();
        $place = Attraction::create(['destination_id' => $destination->id, 'name' => 'Local survives', 'slug' => 'local', 'place_type' => 'museum']);
        try {
            app(OpenStreetMapImportService::class)->start($this->scope($destination), null, false);
            $this->fail('A partial provider response was treated as complete.');
        } catch (GeographicException) {
            $this->assertSame('failed', OsmImportRun::firstOrFail()->status);
            $this->assertSame(1, OsmImportRun::firstOrFail()->counters['failed']);
            $this->assertModelExists($place);
        }
        Http::assertSentCount(1);
    }

    public function test_stale_worker_heartbeat_allows_a_new_history_entry_and_keeps_the_old_failure(): void
    {
        Queue::fake([ImportOsmPlacesJob::class]);
        $destination = $this->destination();
        $imports = app(OpenStreetMapImportService::class);
        $scope = $this->scope($destination);
        $old = $imports->start($scope);
        $old->update(['status' => 'running', 'heartbeat_at' => now()->subMinutes(5)]);

        $new = $imports->start($scope);

        $this->assertNotSame($old->id, $new->id);
        $this->assertSame('failed', $old->fresh()->status);
        $this->assertSame('queued', $new->status);
        Queue::assertPushed(ImportOsmPlacesJob::class, 2);
    }

    public function test_primary_scope_conflicts_and_unassigned_coordinate_imports_are_rejected_before_provider_access(): void
    {
        Http::preventStrayRequests();
        $destination = $this->destination();
        $imports = app(OpenStreetMapImportService::class);
        foreach ([['city' => 'Kathmandu', 'lat' => 27.7, 'lng' => 85.3, 'destination_id' => $destination->id], ['lat' => 27.7, 'lng' => 85.3]] as $options) {
            try {
                $imports->prepare($options);
                $this->fail('Ambiguous/unassigned scope was accepted.');
            } catch (ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }
        Http::assertNothingSent();
    }

    public function test_an_explicit_destination_cannot_silently_override_a_different_city(): void
    {
        Http::preventStrayRequests();
        $destination = $this->destination();
        try {
            app(OpenStreetMapImportService::class)->prepare(['city' => 'Pokhara', 'destination_id' => $destination->id]);
            $this->fail('A conflicting city/destination assignment was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('city', $exception->errors());
        }
        Http::assertNothingSent();
    }

    public function test_administrative_area_import_is_intersected_with_destination_radius(): void
    {
        Http::preventStrayRequests();
        $destination = $this->destination();

        $scope = app(OpenStreetMapImportService::class)->prepare(['scope_type' => 'area', 'area_id' => 3601234567, 'destination_id' => $destination->id, 'categories' => ['museums']]);

        $this->assertSame(['lat' => 27.7, 'lng' => 85.3, 'radius' => 5000, 'area' => 3601234567], $scope['query']);
        Http::assertNothingSent();
    }

    public function test_city_resolution_excludes_county_only_matches_and_dry_run_creates_no_destination(): void
    {
        $this->providers();
        config(['geographic.providers.nominatim.url' => 'https://nominatim.example.test']);
        Http::fake([
            'https://nominatim.example.test/search*' => Http::response([
                ['display_name' => 'Kathmandu Metropolitan City, Nepal', 'lat' => '27.708317', 'lon' => '85.3205817', 'osm_type' => 'relation', 'osm_id' => 12394677, 'class' => 'boundary', 'type' => 'administrative', 'address' => ['city' => 'Kathmandu', 'country_code' => 'np']],
                ['display_name' => 'Kathmandu District, Nepal', 'lat' => '27.7', 'lon' => '85.3', 'osm_type' => 'relation', 'osm_id' => 4583247, 'class' => 'boundary', 'type' => 'administrative', 'address' => ['county' => 'Kathmandu', 'country_code' => 'np']],
            ]),
            'https://overpass.example.test/api' => Http::response(['elements' => [$this->element(101)]]),
        ]);

        $imports = app(OpenStreetMapImportService::class);
        $scope = $imports->prepare(['city' => 'Kathmandu', 'radius' => 1000, 'categories' => ['museums']]);
        $preview = $imports->preview($scope);

        $this->assertSame('Kathmandu', $scope['destination_data']['name']);
        $this->assertSame(1000, $scope['query']['radius']);
        $this->assertSame(1, $preview['counters']['created']);
        $this->assertDatabaseCount('destinations', 0);
        $this->assertDatabaseCount('osm_import_runs', 0);
        Http::assertSentCount(2);
    }

    public function test_sync_command_queues_the_sync_operation_and_failed_job_is_visible(): void
    {
        Http::preventStrayRequests();
        Queue::fake([ImportOsmPlacesJob::class]);
        $destination = $this->destination();

        $this->artisan('osm:sync', ['--city' => 'Kathmandu', '--category' => ['museums']])->assertSuccessful();

        $run = OsmImportRun::firstOrFail();
        $this->assertSame($destination->id, $run->destination_id);
        $this->assertSame('sync', $run->operation);
        $job = new ImportOsmPlacesJob($run->id);
        $job->failed(new \RuntimeException('Fixture worker shutdown'));
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertNotNull($run->fresh()->finished_at);
        Queue::assertPushed(ImportOsmPlacesJob::class, fn ($queued) => $queued->runId === $run->id);
        Http::assertNothingSent();
    }

    public function test_a_district_only_city_search_preserves_its_actual_geographic_type(): void
    {
        $this->providers();
        config(['geographic.providers.nominatim.url' => 'https://nominatim.example.test']);
        Http::fake(['https://nominatim.example.test/search*' => Http::response([
            ['display_name' => 'Chitwan District, Nepal', 'lat' => '27.6', 'lon' => '84.4', 'osm_type' => 'relation', 'osm_id' => 123456, 'class' => 'boundary', 'type' => 'administrative', 'address' => ['county' => 'Chitwan', 'country_code' => 'np']],
        ])]);

        $scope = app(OpenStreetMapImportService::class)->prepare(['city' => 'Chitwan', 'radius' => 1000, 'categories' => ['museums']]);

        $this->assertSame('Chitwan', $scope['destination_data']['name']);
        $this->assertSame('district', $scope['destination_data']['destination_type']);
        $this->assertSame(['lat' => 27.6, 'lng' => 84.4, 'radius' => 1000], $scope['query']);
        $this->assertDatabaseCount('destinations', 0);
        Http::assertSentCount(1);
    }

    private function scope(Destination $destination): array
    {
        return app(OpenStreetMapImportService::class)->prepare(['lat' => 27.7, 'lng' => 85.3, 'radius' => 1000, 'destination_id' => $destination->id, 'categories' => ['museums']]);
    }

    private function destination(): Destination
    {
        return Destination::create(['name' => 'Kathmandu', 'slug' => 'kathmandu', 'destination_type' => 'city', 'latitude' => 27.7, 'longitude' => 85.3]);
    }

    private function providers(): void
    {
        Http::preventStrayRequests();
        config(['geographic.providers.overpass.url' => 'https://overpass.example.test/api', 'geographic.retries' => 0]);
    }

    private function fakeOverpass(array $elements): void
    {
        $this->providers();
        Http::fake(['https://overpass.example.test/api' => Http::response(['elements' => $elements])]);
    }

    private function element(int $id, array $tags = [], string $type = 'node'): array
    {
        $element = ['type' => $type, 'id' => $id, 'version' => 2, 'tags' => array_replace(['name' => 'Museum '.$id, 'tourism' => 'museum'], $tags)];

        return $element + ($type === 'node' ? ['lat' => 27.7, 'lon' => 85.3] : ['center' => ['lat' => 27.7, 'lon' => 85.3]]);
    }
}
