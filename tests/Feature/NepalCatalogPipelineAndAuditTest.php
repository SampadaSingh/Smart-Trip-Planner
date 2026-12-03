<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Models\Place;
use App\Models\PlaceCategory;
use App\Models\Trip;
use App\Models\User;
use App\Services\Geographic\DataQualityAuditService;
use App\Services\Geographic\GeocodingService;
use App\Services\Geographic\GeographicException;
use App\Services\Geographic\NepalCatalogImportService;
use App\Services\Geographic\OsmImportService;
use App\Services\Planning\ItineraryInput;
use App\Services\Planning\PlanningReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\PlanningCatalogFixture;
use Tests\TestCase;

class NepalCatalogPipelineAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nepal_catalog_tests_'.bin2hex(random_bytes(4));
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempDir);
        parent::tearDown();
    }

    public function test_nepal_snapshot_pipeline_is_idempotent_deduplicates_node_way_protects_curated_and_marks_stale(): void
    {
        $kathmandu = Destination::create([
            'name' => 'Kathmandu',
            'slug' => 'kathmandu',
            'destination_type' => 'city',
            'country_code' => 'NP',
            'latitude' => 27.7172,
            'longitude' => 85.3240,
            'is_active' => true,
        ]);

        // Seed curated attraction whose name must NOT be overwritten
        $curatedCat = AttractionCategory::create(['name' => 'Heritage', 'slug' => 'heritage', 'is_active' => true]);
        $curated = Attraction::create([
            'destination_id' => $kathmandu->id,
            'category_id' => $curatedCat->id,
            'name' => 'Swayambhunath Stupa (Curated)',
            'slug' => 'swayambhunath-stupa',
            'place_type' => 'attraction',
            'latitude' => 27.7149,
            'longitude' => 85.2903,
            'osm_type' => 'node',
            'osm_id' => 1001,
            'wikidata_id' => 'Q829524',
            'curated_fields' => ['name'],
            'source_provider' => 'osm',
            'is_active' => true,
        ]);

        $snapshot1 = $this->tempDir.DIRECTORY_SEPARATOR.'nepal_1.json';
        file_put_contents($snapshot1, json_encode([
            [
                'name' => 'Swayambhu External Name',
                'osm_type' => 'node',
                'osm_id' => 1001,
                'wikidata_id' => 'Q829524',
                'category' => 'heritage',
                'destination' => 'Kathmandu',
                'latitude' => 27.7149,
                'longitude' => 85.2903,
                'website' => 'https://swayambhu.example.np',
            ],
            // Same physical place appearing as an OSM way with matching Wikidata ID -> deduplicated, not duplicated
            [
                'name' => 'Swayambhu Way Boundary',
                'osm_type' => 'way',
                'osm_id' => 2002,
                'wikidata_id' => 'Q829524',
                'category' => 'heritage',
                'destination' => 'Kathmandu',
                'latitude' => 27.7150,
                'longitude' => 85.2904,
            ],
            [
                'name' => 'बौद्धनाथ स्तूप',
                'osm_type' => 'relation',
                'osm_id' => 3003,
                'wikidata_id' => 'Q663760',
                'category' => 'heritage',
                'destination' => 'Kathmandu',
                'latitude' => 27.7215,
                'longitude' => 85.3620,
                'aliases' => ['Boudhanath', 'Bouddhanath Stupa'],
            ],
            // Invalid outside-Nepal record should be rejected in diagnostics without crashing import
            [
                'name' => 'Eiffel Tower Wrong Snapshot',
                'osm_type' => 'node',
                'osm_id' => 9999,
                'category' => 'heritage',
                'destination' => 'Kathmandu',
                'latitude' => 48.8584,
                'longitude' => 2.2945,
            ],
        ]));

        // 1. Dry-run makes ZERO writes
        $this->artisan('catalog:import-nepal', ['file' => $snapshot1, '--provider' => 'osm', '--dry-run' => true])
            ->assertExitCode(0);
        $this->assertSame(1, Attraction::count());
        $this->assertSame(0, OsmImportRun::count());

        // 2. First real run (partial because Eiffel Tower outside-Nepal item is skipped & recorded)
        $pipeline = app(NepalCatalogImportService::class);
        $first = $pipeline->importSnapshot($snapshot1, 'osm', false, false);
        $this->assertSame('partial', $first['status']);
        $this->assertSame(1, $first['counters']['skipped']);
        // Only 2 real Nepal attractions exist (curated Swayambhu + Boudhanath) — way 2002 deduplicated & Paris rejected
        $this->assertSame(2, Attraction::count());
        $this->assertSame('Swayambhunath Stupa (Curated)', $curated->fresh()->name);
        $this->assertDatabaseHas('place_review_tasks', [
            'entity_type' => 'attraction',
            'entity_id' => $curated->id,
            'task_type' => 'field_conflict',
            'field_name' => 'name',
        ]);
        $this->assertDatabaseHas('place_aliases', [
            'entity_type' => 'attraction',
            'alias' => 'Bouddhanath Stupa',
        ]);

        // Downloadable CSV error report contains the outside-Nepal skipped row
        $run = OsmImportRun::findOrFail($first['run_id']);
        $csv = $pipeline->exportErrorReportCsv($run);
        $this->assertStringContainsString('Eiffel Tower Wrong Snapshot', $csv);

        // 3. Idempotent re-run creates 0 new attractions
        $second = $pipeline->importSnapshot($snapshot1, 'osm', false, false);
        $this->assertSame(0, $second['counters']['created']);
        $this->assertSame(2, Attraction::count());

        // 4. Newer snapshot omitting Boudhanath with --mark-stale marks it stale instead of deleting
        $snapshot2 = $this->tempDir.DIRECTORY_SEPARATOR.'nepal_2.json';
        file_put_contents($snapshot2, json_encode([
            [
                'name' => 'Swayambhu External Name',
                'osm_type' => 'node',
                'osm_id' => 1001,
                'wikidata_id' => 'Q829524',
                'category' => 'heritage',
                'destination' => 'Kathmandu',
                'latitude' => 27.7149,
                'longitude' => 85.2903,
            ],
        ]));
        $third = $pipeline->importSnapshot($snapshot2, 'osm', false, true);
        $this->assertSame(1, $third['counters']['stale_marked']);
        $boudha = Attraction::where('osm_type', 'relation')->where('osm_id', 3003)->firstOrFail();
        $this->assertTrue($boudha->is_stale);
        $this->assertSame('stale', $boudha->readiness_status);
    }

    public function test_geojsonseq_importer_corrects_bad_country_tag_inside_nepal_and_audit_is_non_destructive(): void
    {
        PlaceCategory::create(['slug' => 'attractions', 'name' => 'Attractions']);
        $geoPath = $this->tempDir.DIRECTORY_SEPARATOR.'nepal.geojsonseq';
        file_put_contents($geoPath, implode("\n", [
            json_encode([
                'type' => 'Feature',
                'properties' => [
                    '@type' => 'node',
                    '@id' => 70001,
                    'name' => 'Thamel Craft Shop',
                    'tourism' => 'attraction',
                    'addr:country' => 'MY', // Incorrect country tag inside Kathmandu
                ],
                'geometry' => ['type' => 'Point', 'coordinates' => [85.3110, 27.7154]],
            ]),
            json_encode([
                'type' => 'Feature',
                'properties' => [
                    '@type' => 'node',
                    '@id' => 70002,
                    'name' => 'Foreign Point',
                    'tourism' => 'attraction',
                    'addr:country' => 'NP',
                ],
                'geometry' => ['type' => 'Point', 'coordinates' => [2.3522, 48.8566]],
            ]),
        ])."\n");

        $result = app(OsmImportService::class)->import($geoPath, 'NP', 100, false);
        $this->assertSame(2, $result['statistics']['created']);

        // Inside-Nepal record coerced to NP instead of trusting wrong addr:country=MY
        $thamel = Place::where('osm_id', 70001)->firstOrFail();
        $this->assertSame('NP', $thamel->country_code);
        $this->assertSame('ODbL-1.0', $thamel->source_license);

        // Non-destructive audit runs and flags the outside-Nepal point without deleting/mutating any row
        $beforeCount = Place::count();
        $this->artisan('catalog:audit', ['--save' => true, '--json' => true])->assertExitCode(0);
        $this->assertSame($beforeCount, Place::count());
        $this->assertDatabaseCount('data_quality_audits', 1);

        $report = app(DataQualityAuditService::class)->run(false);
        $codes = array_column($report['issues'], 'code');
        $this->assertContains('source_outside_nepal_box', $codes);
    }

    public function test_itinerary_readiness_and_input_exclude_stale_rejected_draft_and_outside_nepal_attractions(): void
    {
        $fixture = PlanningCatalogFixture::dataset();
        /** @var Attraction $valid */
        $valid = $fixture['places']->first();

        $stale = $valid->replicate(['slug']);
        $stale->slug = 'stale-place';
        $stale->is_stale = true;
        $stale->readiness_status = 'stale';
        $stale->save();

        $rejected = $valid->replicate(['slug']);
        $rejected->slug = 'rejected-place';
        $rejected->readiness_status = 'rejected';
        $rejected->rejected_reason = 'Closed permanently';
        $rejected->is_active = false;
        $rejected->save();

        $draft = $valid->replicate(['slug']);
        $draft->slug = 'draft-place';
        $draft->readiness_status = 'draft';
        $draft->verification_status = 'unverified';
        $draft->save();

        $outside = $valid->replicate(['slug']);
        $outside->slug = 'outside-nepal-place';
        $outside->latitude = 48.8566;
        $outside->longitude = 2.3522;
        $outside->save();

        $readiness = app(PlanningReadinessService::class);
        $this->assertTrue($readiness->check($valid)['ready']);
        $this->assertFalse($readiness->check($stale)['ready']);
        $this->assertFalse($readiness->check($rejected)['ready']);
        $this->assertFalse($readiness->check($draft)['ready']);
        $this->assertFalse($readiness->check($outside)['ready']);

        $traveler = User::factory()->create(['preferred_currency' => 'NPR']);
        $trip = Trip::create([
            'user_id' => $traveler->id,
            'destination_id' => $valid->destination_id,
            'title' => 'Kathmandu Planning Test',
            'trip_type' => 'city',
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addDays(6)->toDateString(),
            'timezone' => 'Asia/Kathmandu',
            'daily_start_time' => '08:00:00',
            'daily_end_time' => '18:00:00',
            'traveler_count' => 1,
            'travel_pace' => 'balanced',
            'budget_flexibility' => 'flexible',
            'budget_amount' => 5000,
            'budget_currency' => 'NPR',
            'route_type' => 'return_to_start',
            'start_location_text' => 'Kathmandu Center',
            'start_latitude' => 27.7,
            'start_longitude' => 85.3,
            'status' => 'draft',
            'input_revision' => 1,
        ]);
        $trip->destinations()->sync([$valid->destination_id => ['sequence' => 1]]);
        $trip->transportModes()->sync([$fixture['mode']->id]);
        $trip->attractions()->attach($stale->id, ['preference_type' => 'preferred', 'is_selected' => true]);

        $input = app(ItineraryInput::class)->capture($trip);
        $attractions = $input['attractions'];

        $this->assertArrayHasKey('place-'.$valid->id, $attractions);
        $this->assertSame([], $attractions['place-'.$valid->id]['issues']);
        // Explicitly selected stale attraction is surfaced with blocking readiness issues & no routable point
        $this->assertArrayHasKey('place-'.$stale->id, $attractions);
        $this->assertNotEmpty($attractions['place-'.$stale->id]['issues']);
        $this->assertNull($attractions['place-'.$stale->id]['point']);
        // Automatic pool strictly excludes rejected, draft, and outside-Nepal records
        $this->assertArrayNotHasKey('place-'.$rejected->id, $attractions);
        $this->assertArrayNotHasKey('place-'.$draft->id, $attractions);
        $this->assertArrayNotHasKey('place-'.$outside->id, $attractions);
    }

    public function test_import_failure_recovery_and_geocoding_provider_guards(): void
    {
        $pokhara = Destination::create([
            'name' => 'Pokhara',
            'slug' => 'pokhara',
            'destination_type' => 'city',
            'country_code' => 'NP',
            'latitude' => 28.2096,
            'longitude' => 83.9856,
            'is_active' => true,
        ]);

        // Partial corrupt NDJSON snapshot: malformed line + valid Nepal record
        $partialPath = $this->tempDir.DIRECTORY_SEPARATOR.'corrupt_and_valid.ndjson';
        file_put_contents($partialPath, implode("\n", [
            '{broken-json-line',
            json_encode([
                'name' => 'Phewa Lake Boat Point',
                'osm_type' => 'node',
                'osm_id' => 88101,
                'category' => 'nature',
                'destination' => 'Pokhara',
                'latitude' => 28.2099,
                'longitude' => 83.9595,
            ]),
        ])."\n");

        $pipeline = app(NepalCatalogImportService::class);
        $failedRun = $pipeline->importSnapshot($partialPath, 'osm', false, false);
        $this->assertSame('partial', $failedRun['status']);
        $this->assertSame(1, $failedRun['counters']['failed']);
        $this->assertSame(1, $failedRun['counters']['created']);
        $this->assertStringContainsString('malformed_json', $pipeline->exportErrorReportCsv(OsmImportRun::findOrFail($failedRun['run_id'])));

        // Recovery snapshot fixes corrupt line and adds missing record without duplicating Phewa Lake
        $recoveredPath = $this->tempDir.DIRECTORY_SEPARATOR.'recovered.ndjson';
        file_put_contents($recoveredPath, implode("\n", [
            json_encode([
                'name' => 'World Peace Pagoda',
                'osm_type' => 'node',
                'osm_id' => 88102,
                'category' => 'heritage',
                'destination' => 'Pokhara',
                'latitude' => 28.2008,
                'longitude' => 83.9447,
            ]),
            json_encode([
                'name' => 'Phewa Lake Boat Point',
                'osm_type' => 'node',
                'osm_id' => 88101,
                'category' => 'nature',
                'destination' => 'Pokhara',
                'latitude' => 28.2099,
                'longitude' => 83.9595,
            ]),
        ])."\n");

        $recovered = $pipeline->importSnapshot($recoveredPath, 'osm', false, false);
        $this->assertSame('succeeded', $recovered['status']);
        $this->assertSame(1, $recovered['counters']['created']);
        $this->assertSame(2, Attraction::where('destination_id', $pokhara->id)->count());

        // Provider guard blocks bulk geocoding against public nominatim.openstreetmap.org
        config([
            'geographic.drivers.geocoder' => 'nominatim',
            'geographic.providers.nominatim.url' => 'https://nominatim.openstreetmap.org',
        ]);
        $geocoder = app(GeocodingService::class);
        $this->expectException(GeographicException::class);
        $geocoder->assertBatchGeocodingAllowed();
    }

    public function test_geocoder_caches_requests_flags_ambiguous_or_outside_nepal_results_and_supports_reverse_geocoding(): void
    {
        Cache::flush();
        Http::preventStrayRequests();
        config([
            'geographic.drivers.geocoder' => 'nominatim',
            'geographic.providers.nominatim.url' => 'https://geocoder.example.np',
            'geographic.providers.nominatim.interval' => 0,
            'geographic.retries' => 0,
        ]);

        Http::fake([
            'https://geocoder.example.np/search*' => Http::response([
                [
                    'display_name' => 'Patan Durbar Square, Lalitpur, Nepal',
                    'lat' => '27.6727',
                    'lon' => '85.3253',
                    'osm_type' => 'way',
                    'osm_id' => 55501,
                    'type' => 'attraction',
                    'category' => 'tourism',
                    'boundingbox' => ['27.671', '27.674', '85.323', '85.327'],
                ],
                [
                    'display_name' => 'Patan Ambiguous Border Outside',
                    'lat' => '25.5000',
                    'lon' => '85.3000',
                    'osm_type' => 'node',
                    'osm_id' => 55502,
                    'type' => 'administrative',
                    'category' => 'boundary',
                    'boundingbox' => ['25.1', '25.9', '85.0', '85.6'],
                ],
            ]),
            'https://geocoder.example.np/reverse*' => Http::response([
                'display_name' => 'Kathmandu Durbar Square, Kathmandu, Nepal',
                'lat' => '27.7042',
                'lon' => '85.3067',
                'osm_type' => 'relation',
                'osm_id' => 66601,
                'type' => 'attraction',
                'category' => 'historic',
            ]),
        ]);

        $geocoder = app(GeocodingService::class);
        $first = $geocoder->search('Patan', 'np');
        $second = $geocoder->search('Patan', 'np'); // Served from cache (no second HTTP call)

        $this->assertCount(2, $first);
        $this->assertSame($first, $second);
        $this->assertTrue($first[0]['requires_confirmation']);
        $this->assertContains('multiple_candidates', $first[0]['confirmation_reasons']);
        $this->assertContains('outside_nepal_boundary', $first[1]['confirmation_reasons']);

        // Advance past minimum 10ms per-host provider interval before hitting /reverse
        $this->travel(1)->seconds();
        $rev = $geocoder->reverse(27.7042, 85.3067);
        $this->assertSame('Kathmandu Durbar Square, Kathmandu, Nepal', $rev['name']);
        $this->assertTrue($rev['nepal_bounds']['in_nepal']);
        Http::assertSentCount(2);
    }
}
