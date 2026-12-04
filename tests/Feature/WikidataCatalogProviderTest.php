<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\Destination;
use App\Models\OsmImportRun;
use App\Models\PlaceFieldProvenance;
use App\Services\Geographic\NepalCatalogImportService;
use App\Services\Geographic\SourcePrecedenceService;
use App\Services\Geographic\WikidataCatalogProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WikidataCatalogProviderTest extends TestCase
{
    use RefreshDatabase;

    private string $snapshotDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->snapshotDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wikidata_catalog_'.bin2hex(random_bytes(4));
        config()->set('catalog.wikidata_snapshot_directory', $this->snapshotDirectory);
        Destination::create([
            'name' => 'Kathmandu',
            'slug' => 'kathmandu',
            'destination_type' => 'city',
            'country_code' => 'NP',
            'latitude' => 27.7172,
            'longitude' => 85.3240,
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->snapshotDirectory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->snapshotDirectory)) {
            rmdir($this->snapshotDirectory);
        }
        parent::tearDown();
    }

    private function fakeResponse(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'query.wikidata.org/sparql*' => Http::response(
                file_get_contents(base_path('tests/Fixtures/wikidata_nepal_response.json')),
                200,
                ['Content-Type' => 'application/sparql-results+json']
            ),
        ]);
    }

    public function test_wikidata_fetch_caches_deduplicates_and_rejects_outside_nepal(): void
    {
        $this->fakeResponse();
        $snapshot = app(WikidataCatalogProvider::class)->snapshot();
        $cached = json_decode(file_get_contents($snapshot), true, 64, JSON_THROW_ON_ERROR);
        $this->assertSame(4, $cached['response_bindings']);
        $this->assertCount(3, $cached['records']);
        $this->assertSame('https://www.wikidata.org/wiki/Q900000001', $cached['records'][0]['source_url']);
        $this->assertSame('https://commons.wikimedia.org/wiki/Special:FilePath/Fixture.jpg', $cached['records'][0]['commons_image_url']);

        $dry = app(NepalCatalogImportService::class)->importSnapshot($snapshot, 'wikidata', true);
        $this->assertSame('dry-run', $dry['status']);
        $this->assertSame(3, $dry['counters']['total']);
        $this->assertSame(2, $dry['counters']['created']);
        $this->assertSame(1, $dry['counters']['skipped']);
        $this->assertSame('Foreign Fixture Museum', $dry['error_report']['outside_nepal'][0]['name']);
        $this->assertSame(0, Attraction::count());
        $this->assertSame(0, OsmImportRun::count());

        $real = app(NepalCatalogImportService::class)->importSnapshot($snapshot, 'wikidata');
        $this->assertSame(2, $real['counters']['created']);
        $this->assertSame(2, Attraction::count());
        $place = Attraction::where('wikidata_id', 'Q900000001')->firstOrFail();
        $this->assertSame('needs_review', $place->readiness_status);
        $this->assertSame('unknown', $place->hours_status);
        $this->assertNull($place->entrance_fee);
        $this->assertNull($place->fee_currency);
        $this->assertNull($place->opening_hours);
        $this->assertNull($place->accessibility_notes);
        $this->assertSame('https://en.wikipedia.org/wiki/Fixture_Kathmandu_Temple', $place->wikipedia);
        $this->assertSame('https://commons.wikimedia.org/wiki/Special:FilePath/Fixture.jpg', $place->commons_image_url);
        $this->assertDatabaseHas('place_field_provenances', [
            'entity_type' => 'attraction',
            'entity_id' => $place->id,
            'field_name' => 'wikidata_id',
            'provider' => 'wikidata',
            'source_url' => 'https://www.wikidata.org/wiki/Q900000001',
            'is_active' => true,
        ]);

        $again = app(NepalCatalogImportService::class)->importSnapshot($snapshot, 'wikidata');
        $this->assertSame(0, $again['counters']['created']);
        $this->assertSame(2, $again['counters']['duplicate_candidates']);
        $this->assertSame(2, Attraction::count());
        $this->assertSame($snapshot, app(WikidataCatalogProvider::class)->snapshot());
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'query.wikidata.org/sparql')
            && $request->method() === 'POST'
            && str_contains($request->header('User-Agent')[0], 'SmartTripPlanner/1.0'));
    }

    public function test_wikidata_id_matches_existing_attraction_and_protects_reviewed_and_authority_fields(): void
    {
        $this->fakeResponse();
        $destination = Destination::firstOrFail();
        $existing = Attraction::create([
            'destination_id' => $destination->id,
            'name' => 'Human Reviewed Museum',
            'slug' => 'human-reviewed-museum',
            'place_type' => 'museum',
            'latitude' => 27.718,
            'longitude' => 85.325,
            'wikidata_id' => 'Q900000003',
            'website' => 'https://official.example.org',
            'source_provider' => 'official_authority',
            'source_url' => 'https://official.example.org/museum',
            'curated_fields' => ['name'],
            'verification_status' => 'needs_review',
            'readiness_status' => 'needs_review',
            'is_active' => true,
        ]);
        app(SourcePrecedenceService::class)->applyFieldUpdate($existing, 'website', $existing->website, [
            'provider' => 'official_authority',
            'source_url' => $existing->source_url,
        ]);
        app(SourcePrecedenceService::class)->applyFieldUpdate($existing, 'latitude', $existing->latitude, [
            'provider' => 'official_authority',
            'source_url' => $existing->source_url,
        ]);

        $snapshot = app(WikidataCatalogProvider::class)->snapshot();
        $dry = app(NepalCatalogImportService::class)->importSnapshot($snapshot, 'wikidata', true);
        $this->assertSame(1, $dry['counters']['duplicate_candidates']);
        $this->assertSame(1, $dry['counters']['updated']);

        app(NepalCatalogImportService::class)->importSnapshot($snapshot, 'wikidata');
        $this->assertSame('Human Reviewed Museum', $existing->fresh()->name);
        $this->assertSame('https://official.example.org', $existing->fresh()->website);
        $this->assertSame('https://official.example.org/museum', $existing->fresh()->source_url);
        $this->assertSame(1, Attraction::where('wikidata_id', 'Q900000003')->count());
        $this->assertDatabaseHas('place_field_provenances', [
            'entity_type' => 'attraction',
            'entity_id' => $existing->id,
            'field_name' => 'website',
            'provider' => 'official_authority',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('place_field_provenances', [
            'entity_type' => 'attraction',
            'entity_id' => $existing->id,
            'field_name' => 'latitude',
            'provider' => 'official_authority',
            'is_active' => true,
        ]);
        $this->assertSame('pending_review', PlaceFieldProvenance::where('entity_type', 'attraction')
            ->where('entity_id', $existing->id)->where('field_name', 'website')
            ->where('provider', 'wikidata')->firstOrFail()->review_status);
    }

    public function test_wikidata_snapshot_cannot_supply_fee_hours_or_accessibility(): void
    {
        $this->fakeResponse();
        $snapshot = app(WikidataCatalogProvider::class)->snapshot();
        $payload = json_decode(file_get_contents($snapshot), true, 64, JSON_THROW_ON_ERROR);
        $payload['records'][0]['entrance_fee'] = 500;
        $payload['records'][0]['opening_hours'] = '09:00-17:00';
        $payload['records'][0]['accessibility_notes'] = 'Accessible';
        file_put_contents($snapshot, json_encode($payload, JSON_THROW_ON_ERROR));

        app(NepalCatalogImportService::class)->importSnapshot($snapshot, 'wikidata');
        $place = Attraction::where('wikidata_id', 'Q900000001')->firstOrFail();
        $this->assertNull($place->entrance_fee);
        $this->assertNull($place->fee_currency);
        $this->assertNull($place->opening_hours);
        $this->assertNull($place->accessibility_notes);
        $this->assertSame('unknown', $place->hours_status);
        $this->assertSame('needs_review', $place->readiness_status);
    }
}
