<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Services\Geographic\GeographicException;
use App\Services\Geographic\PbfImportService;
use App\Services\Geographic\PbfSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PbfImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_stream_populates_destinations_and_pois_by_nearest_locality_and_preserves_curated_fields_on_repeat(): void
    {
        Http::preventStrayRequests();
        $imports = app(PbfImportService::class);
        $result = $imports->import($this->manifest());
        $this->assertSame('succeeded', $result['status']);
        $this->assertSame(3, $result['counters']['created']);
        $this->assertDatabaseCount('destinations', 2);
        $this->assertDatabaseCount('attractions', 3);
        $museum = Attraction::where('osm_id', 101)->firstOrFail();
        $park = Attraction::where('osm_id', 102)->firstOrFail();
        $this->assertSame('Fixture Town', $museum->destination->name);
        $this->assertSame('Second Fixture Town', $park->destination->name);
        $museum->update(['name' => 'Reviewed museum', 'curated_fields' => ['name']]);
        $result = $imports->import($this->manifest());
        $this->assertSame(0, $result['counters']['created']);
        $this->assertSame(3, $result['counters']['updated']);
        $this->assertSame('Reviewed museum', $museum->fresh()->name);
        $this->assertSame('osm_center', $park->coordinate_source);
        Http::assertNothingSent();
    }

    public function test_dry_run_is_write_free_and_reports_eligible_records(): void
    {
        $result = app(PbfImportService::class)->import($this->manifest(), true);
        $this->assertSame('dry-run', $result['status']);
        $this->assertSame(3, $result['counters']['eligible']);
        $this->assertDatabaseCount('destinations', 0);
        $this->assertDatabaseCount('attractions', 0);
        $this->assertDatabaseCount('osm_import_runs', 0);
    }

    public function test_inactive_and_out_of_range_localities_do_not_capture_pois(): void
    {
        Destination::create(['name' => 'Inactive', 'slug' => 'inactive', 'destination_type' => 'town', 'country_code' => 'NP', 'latitude' => 27.7, 'longitude' => 85.3, 'source_url' => 'https://www.openstreetmap.org/node/100', 'is_active' => false]);
        $result = app(PbfImportService::class)->import($this->manifest());
        $this->assertSame('partial', $result['status']);
        $this->assertSame(2, $result['counters']['skipped']);
        $this->assertDatabaseCount('attractions', 1);
    }

    public function test_interrupted_batch_can_resume_from_committed_checkpoint(): void
    {
        $lock = Cache::lock('geographic:import:execution', 80);
        $lock->get();
        try {
            app(PbfImportService::class)->import($this->manifest());
            $this->fail('Import must not overlap another geographic writer.');
        } catch (GeographicException $exception) {
            $this->assertStringContainsString('Another geographic batch', $exception->getMessage());
        } finally {
            $lock->release();
        }
        $run = OsmImportRun::firstOrFail();
        $this->assertSame('failed', $run->status);
        $this->assertDatabaseCount('attractions', 0);
        $result = app(PbfImportService::class)->import($this->manifest(), false, $run->id);
        $this->assertSame('succeeded', $result['status']);
        $this->assertSame(3, $result['counters']['created']);
        $this->assertSame(2, $run->fresh()->attempts);
        // A committed checkpoint also prevents replay when recovering a lost final status update.
        $run->refresh()->update(['status' => 'partial']);
        $result = app(PbfImportService::class)->import($this->manifest(), false, $run->id);
        $this->assertSame(0, $result['counters']['updated']);
        $this->assertDatabaseCount('attractions', 3);
    }

    public function test_changed_source_is_rejected_before_any_catalog_writes(): void
    {
        $manifest = $this->manifest();
        $manifest['sha256'] = str_repeat('0', 64);
        try {
            app(PbfImportService::class)->import($manifest);
            $this->fail('Changed source accepted.');
        } catch (GeographicException $exception) {
            $this->assertStringContainsString('source changed', $exception->getMessage());
        }
        $this->assertDatabaseCount('destinations', 0);
        $this->assertDatabaseCount('osm_import_runs', 0);
    }

    public function test_np_shortcut_dispatches_to_pbf_without_overpass(): void
    {
        Http::preventStrayRequests();
        $this->mock(PbfSource::class, function ($mock) {
            $mock->shouldReceive('checkDependencies')->once();
            $mock->shouldReceive('prepare')->once()->with('NP', null, false, config('geographic.categories'))->andReturn($this->manifest());
        });
        $this->artisan('osm:import', ['file' => 'NP', '--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('attractions', 0);
        Http::assertNothingSent();
    }

    public function test_unsupported_region_fails_before_download(): void
    {
        Http::preventStrayRequests();
        $this->artisan('osm:import-pbf', ['region' => 'XX'])->assertFailed();
        Http::assertNothingSent();
    }

    private function manifest(): array
    {
        $path = base_path('tests/Fixtures/osm-pbf.ndjson');

        return ['path' => $path, 'sha256' => hash_file('sha256', $path), 'pbf_sha256' => 'fixture', 'source_url' => null, 'region' => 'NP'];
    }
}
