<?php

namespace Tests\Integration;

use App\Models\Attraction;
use App\Models\Destination;
use App\Services\Geographic\OpenStreetMapImportService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PDO;
use Tests\TestCase;

class MySqlGeographicStorageTest extends TestCase
{
    public function test_populated_mysql_upgrade_preserves_places_and_enforces_geographic_identity(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $config = config('database.connections.mysql');
        $this->assertEmpty($config['url']);
        $this->assertContains($config['host'], ['127.0.0.1', 'localhost', '::1']);
        $schema = 'smart_trip_planner_phase4_test_'.bin2hex(random_bytes(6));
        $this->assertMatchesRegularExpression('/\Asmart_trip_planner_phase4_test_[a-f0-9]{12}\z/', $schema);
        $this->assertNotSame($config['database'], $schema);
        $server = new PDO("mysql:host={$config['host']};port={$config['port']};charset=utf8mb4", $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $server->exec("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $config['database'] = $schema;
        config(['database.connections.phase4_mysql' => $config, 'database.default' => 'phase4_mysql']);
        DB::purge('phase4_mysql');
        $baseline = array_values(array_filter(glob(database_path('migrations/*.php')), fn ($path) => basename($path) < '2026_12_01_112153_add_geographic_metadata_to_attractions_table.php'));
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'phase4_mysql', '--path' => $baseline, '--realpath' => true, '--force' => true]), Artisan::output());
        $destination = Destination::create(['name' => 'Fixture Kathmandu', 'slug' => 'fixture-kathmandu', 'destination_type' => 'city', 'latitude' => '27.7000000', 'longitude' => '85.3000000']);
        $manualId = DB::table('attractions')->insertGetId(['destination_id' => $destination->id, 'name' => 'Legacy manual', 'slug' => 'legacy-manual', 'place_type' => 'museum', 'osm_type' => 'node', 'osm_id' => 987654, 'latitude' => '27.7000000', 'longitude' => '85.3000000', 'entrance_fee' => '75.50', 'verification_status' => 'verified']);
        $before = (array) DB::table('attractions')->find($manualId);

        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'phase4_mysql', '--force' => true]), Artisan::output());

        $after = (array) DB::table('attractions')->find($manualId);
        $this->assertSame($before, array_intersect_key($after, $before));
        $this->assertNull($after['osm_snapshot']);
        $this->assertRejected(['osm_type' => 'node', 'osm_id' => 987654], 1062, $destination->id);
        $this->assertRejected(['latitude' => 90.0000001, 'longitude' => 0], 3819, $destination->id);
        $this->assertRejected(['latitude' => 27.7], 3819, $destination->id);
        $this->assertRejected(['osm_type' => 'bogus', 'osm_id' => 1], 3819, $destination->id);
        $this->assertRejected(['osm_type' => 'node'], 3819, $destination->id);
        $this->assertRejected(['osm_id' => 1], 3819, $destination->id);
        $this->assertRejected(['osm_type' => 'node', 'osm_id' => 0], 3819, $destination->id);
        // A different OSM element type with the same numeric ID is a different object.
        $relation = Attraction::create(['destination_id' => $destination->id, 'name' => 'Relation', 'slug' => 'relation', 'place_type' => 'museum', 'osm_type' => 'relation', 'osm_id' => 987654, 'latitude' => 27.7, 'longitude' => 85.3, 'osm_tags' => ['tourism' => 'museum']]);
        $this->assertSame(['tourism' => 'museum'], $relation->fresh()->osm_tags);
        $this->assertSame('27.7000000', $relation->fresh()->latitude);
        Http::preventStrayRequests();
        config(['geographic.providers.overpass.url' => 'https://overpass.mysql-test.example/api', 'geographic.retries' => 0]);
        Http::fake(['https://overpass.mysql-test.example/api' => Http::response(['elements' => [['type' => 'node', 'id' => 987654, 'lat' => 27.701, 'lon' => 85.301, 'tags' => ['name' => 'Provider replacement', 'tourism' => 'museum']]]])]);
        $imports = app(OpenStreetMapImportService::class);
        $scope = $imports->prepare(['destination_id' => $destination->id, 'lat' => 27.7, 'lng' => 85.3, 'radius' => 1000, 'categories' => ['museums']]);
        $first = $imports->start($scope, null, false);
        $second = $imports->start($scope, null, false);
        $this->assertSame('succeeded', $first->status);
        $this->assertSame(1, $second->counters['updated']);
        $this->assertSame(0, $second->counters['created']);
        $this->assertDatabaseHas('attractions', ['id' => $manualId, 'name' => 'Legacy manual', 'entrance_fee' => '75.50']);
        $this->assertSame('Provider replacement', Attraction::findOrFail($manualId)->osm_snapshot['name']);
        Http::assertSentCount(1);

        // Only this generated fixture is rolled back; no application schema is touched.
        $migration = require database_path('migrations/2026_12_01_112153_add_geographic_metadata_to_attractions_table.php');
        $migration->down();
        $remainingChecks = DB::select("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attractions' AND CONSTRAINT_TYPE = 'CHECK'");
        $this->assertCount(0, $remainingChecks);
        $this->assertSame('Legacy manual', DB::table('attractions')->where('id', $manualId)->value('name'));
        $migration->up();
        $this->assertSame('Legacy manual', DB::table('attractions')->where('id', $manualId)->value('name'));
        // The generated schema is intentionally retained for inspection.
    }

    private function assertRejected(array $fields, int $driverCode, int $destinationId): void
    {
        try {
            DB::table('attractions')->insert($fields + ['destination_id' => $destinationId, 'name' => 'Rejected fixture', 'slug' => 'rejected-'.bin2hex(random_bytes(3)), 'place_type' => 'museum']);
            $this->fail('Invalid geographic metadata was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame($driverCode, (int) $exception->errorInfo[1]);
        }
    }
}
