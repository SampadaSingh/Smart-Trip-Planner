<?php

namespace Tests\Feature;

use App\Models\OsmImportLog;
use App\Models\Place;
use App\Services\Geographic\GeometryService;
use App\Services\Geographic\OsmCategoryMapper;
use App\Services\Geographic\OsmImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OsmGeoJsonImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_streaming_import_skips_roads_and_bad_records_preserves_names_and_logs_errors(): void
    {
        Http::preventStrayRequests();
        $result = app(OsmImportService::class)->import($this->fixture(), 'NP', 1);
        $this->assertSame('partial', $result['status']);
        $this->assertSame(9, $result['statistics']['records']);
        $this->assertSame(6, $result['statistics']['eligible']);
        $this->assertSame(5, $result['statistics']['created']);
        $this->assertSame(1, $result['statistics']['updated']);
        $this->assertSame(1, $result['statistics']['skipped']);
        $this->assertSame(2, $result['statistics']['invalid']);
        $this->assertDatabaseCount('places', 5);
        $museum = Place::where('osm_id', 101)->firstOrFail();
        $this->assertSame('Mountain Museum', $museum->names['en']);
        $this->assertSame('संग्रहालय', $museum->name);
        $this->assertSame('+977-123', $museum->phone);
        $this->assertSame('Mo-Fr 09:00-17:00', $museum->osm_tags['opening_hours']);
        $this->assertSame('Polygon', Place::where('osm_type', 'way')->where('osm_id', 102)->firstOrFail()->geometry['type']);
        $this->assertDatabaseHas('places', ['osm_type' => 'relation', 'osm_id' => 103]);
        $this->assertDatabaseMissing('places', ['osm_type' => 'way', 'osm_id' => 103]);
        $log = OsmImportLog::findOrFail($result['log_id']);
        $this->assertCount(2, $log->samples);
        $this->assertSame(hash_file('sha256', $this->fixture()), $log->source_sha256);
        $this->assertDatabaseCount('attractions', 0);
        Http::assertNothingSent();
    }

    public function test_repeat_import_is_idempotent_and_keeps_first_import_timestamp_and_ids(): void
    {
        $this->freezeTime();
        $service = app(OsmImportService::class);
        $service->import($this->fixture());
        $ids = Place::orderBy('id')->pluck('id')->all();
        $first = Place::firstOrFail()->imported_at->toIso8601String();
        $this->travel(1)->hours();
        $result = $service->import($this->fixture());
        $this->assertSame(0, $result['statistics']['created']);
        $this->assertSame($ids, Place::orderBy('id')->pluck('id')->all());
        $this->assertSame($first, Place::firstOrFail()->imported_at->toIso8601String());
        $this->assertTrue(Place::firstOrFail()->last_synced_at->greaterThan(Place::firstOrFail()->imported_at));
    }

    public function test_dry_run_command_does_not_modify_any_database_tables(): void
    {
        $this->artisan('osm:import', ['file' => $this->fixture(), '--country' => 'NP', '--batch' => 2, '--dry-run' => true])->assertFailed();
        $this->assertDatabaseCount('places', 0);
        $this->assertDatabaseCount('place_categories', 0);
        $this->assertDatabaseCount('osm_import_logs', 0);
    }

    public function test_record_separator_and_final_line_without_newline_are_accepted(): void
    {
        Storage::fake('local');
        $line = explode("\n", file_get_contents($this->fixture()))[0];
        Storage::disk('local')->put('fixture.jsonseq', "\x1e".$line);
        $result = app(OsmImportService::class)->import(Storage::disk('local')->path('fixture.jsonseq'));
        $this->assertSame('succeeded', $result['status']);
        $this->assertDatabaseCount('places', 1);
    }

    public function test_missing_identity_is_rejected_and_numeric_counter_is_never_an_osm_id(): void
    {
        Storage::fake('local');
        $feature = ['type' => 'Feature', 'id' => 999, 'properties' => ['tourism' => 'museum'], 'geometry' => ['type' => 'Point', 'coordinates' => [85, 27]]];
        Storage::disk('local')->put('missing.jsonseq', json_encode($feature));
        $result = app(OsmImportService::class)->import(Storage::disk('local')->path('missing.jsonseq'));
        $this->assertSame(1, $result['statistics']['invalid']);
        $this->assertSame(1, $result['statistics']['reasons']['missing_osm_identity']);
        $this->assertDatabaseCount('places', 0);
    }

    public function test_oversized_records_are_drained_once_and_the_next_record_is_imported(): void
    {
        Storage::fake('local');
        config(['osm-import.max_record_bytes' => 1000]);
        $line = explode("\n", file_get_contents($this->fixture()))[0];
        Storage::disk('local')->put('large.jsonseq', str_repeat('x', 3000)."\n".$line."\n");
        $result = app(OsmImportService::class)->import(Storage::disk('local')->path('large.jsonseq'));
        $this->assertSame(2, $result['statistics']['records']);
        $this->assertSame(1, $result['statistics']['reasons']['oversized_record']);
        $this->assertDatabaseCount('places', 1);
    }

    public function test_failed_database_batch_rolls_back_places_and_categories_and_records_failure(): void
    {
        DB::listen(function ($query): void {
            if (str_starts_with($query->sql, 'insert into "places"')) {
                throw new \RuntimeException('Fixture batch failure');
            }
        });
        try {
            app(OsmImportService::class)->import($this->fixture());
            $this->fail('Database failure was ignored.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fixture batch failure', $exception->getMessage());
        }
        $this->assertDatabaseCount('places', 0);
        $this->assertDatabaseCount('place_categories', 0);
        $this->assertDatabaseHas('osm_import_logs', ['status' => 'failed', 'error' => 'Fixture batch failure']);
    }

    public function test_validation_samples_remain_bounded(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('invalid.jsonseq', str_repeat("NOT JSON\n", 60));
        $result = app(OsmImportService::class)->import(Storage::disk('local')->path('invalid.jsonseq'));
        $this->assertSame(60, $result['statistics']['invalid']);
        $this->assertCount(50, $result['samples']);
    }

    #[DataProvider('geometries')]
    public function test_supported_geometry_types_have_valid_representatives(array $geometry, float $latitude, float $longitude): void
    {
        $point = app(GeometryService::class)->representative($geometry);
        $this->assertEqualsWithDelta($latitude, $point['latitude'], 0.000001);
        $this->assertEqualsWithDelta($longitude, $point['longitude'], 0.000001);
    }

    public static function geometries(): array
    {
        return [
            [['type' => 'Point', 'coordinates' => [85, 27]], 27, 85],
            [['type' => 'LineString', 'coordinates' => [[84, 26], [86, 28]]], 27, 85],
            [['type' => 'MultiPoint', 'coordinates' => [[84, 26], [86, 28]]], 27, 85],
            [['type' => 'MultiLineString', 'coordinates' => [[[84, 26], [86, 28]]]], 27, 85],
            [['type' => 'Polygon', 'coordinates' => [[[84, 26], [86, 26], [86, 28], [84, 26]]]], 27, 85],
            [['type' => 'MultiPolygon', 'coordinates' => [[[[84, 26], [86, 26], [86, 28], [84, 26]]]]], 27, 85],
            [['type' => 'GeometryCollection', 'geometries' => [['type' => 'Point', 'coordinates' => [85, 27]]]], 27, 85],
            [['type' => 'LineString', 'coordinates' => [[179, 0], [-179, 2]]], 1, -180],
        ];
    }

    #[DataProvider('invalidGeometries')]
    public function test_invalid_geometry_is_rejected(array $geometry): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(GeometryService::class)->representative($geometry);
    }

    public static function invalidGeometries(): array
    {
        return [[[]], [['type' => 'Point', 'coordinates' => [200, 27]]], [['type' => 'Point', 'coordinates' => [85, -100]]], [['type' => 'LineString', 'coordinates' => [[85, 27]]]], [['type' => 'Polygon', 'coordinates' => [[[85, 27], [86, 27], [86, 28]]]]]];
    }

    #[DataProvider('categories')]
    public function test_category_mapping(array $tags, ?string $slug): void
    {
        $this->assertSame($slug, app(OsmCategoryMapper::class)->map($tags)['slug'] ?? null);
    }

    public static function categories(): array
    {
        return [[['tourism' => 'hotel'], 'accommodation'], [['amenity' => 'restaurant'], 'restaurants'], [['amenity' => 'cafe'], 'cafes'], [['tourism' => 'attraction'], 'attractions'], [['tourism' => 'museum'], 'museums'], [['amenity' => 'place_of_worship'], 'religious'], [['historic' => 'temple'], 'historic'], [['natural' => 'peak'], 'nature'], [['leisure' => 'park'], 'parks'], [['tourism' => 'viewpoint'], 'viewpoints'], [['aeroway' => 'aerodrome'], 'transportation'], [['shop' => 'outdoor'], 'shopping'], [['amenity' => 'pharmacy'], 'healthcare'], [['amenity' => 'atm'], 'financial'], [['place' => 'city'], 'cities'], [['place' => 'village'], 'villages'], [['highway' => 'trailhead'], 'trekking'], [['highway' => 'path'], null], [['highway' => 'primary'], null]];
    }

    private function fixture(): string
    {
        return base_path('tests/Fixtures/osm-places.geojsonseq');
    }
}
