<?php

namespace Tests\Integration;

use App\Models\Place;
use App\Services\Geographic\OsmImportService;
use App\Services\Geographic\PlaceSearchService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class MySqlOsmPlaceCatalogTest extends TestCase
{
    public function test_isolated_mysql_catalog_upgrade_import_json_and_exact_nearby_queries(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $config = config('database.connections.mysql');
        $this->assertEmpty($config['url']);
        $this->assertContains($config['host'], ['127.0.0.1', 'localhost', '::1']);
        $schema = 'smart_trip_planner_osm_test_'.bin2hex(random_bytes(6));
        $this->assertMatchesRegularExpression('/\Asmart_trip_planner_osm_test_[a-f0-9]{12}\z/', $schema);
        $this->assertNotSame($config['database'], $schema);
        $server = new PDO("mysql:host={$config['host']};port={$config['port']};charset=utf8mb4", $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $server->exec("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $config['database'] = $schema;
        config(['database.connections.osm_fixture_mysql' => $config, 'database.default' => 'osm_fixture_mysql']);
        DB::purge('osm_fixture_mysql');
        $this->assertSame($schema, DB::scalar('SELECT DATABASE()'));
        $migration = database_path('migrations/2026_12_01_154242_create_osm_place_catalog_tables.php');
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'osm_fixture_mysql', '--path' => [$migration], '--realpath' => true, '--force' => true]), Artisan::output());
        $file = base_path('tests/Fixtures/osm-places.geojsonseq');
        app(OsmImportService::class)->import($file, 'NP', 1);
        $again = app(OsmImportService::class)->import($file);
        $this->assertSame(0, $again['statistics']['created']);
        $this->assertDatabaseCount('places', 5);
        $this->assertSame('Mountain Museum', Place::where('osm_id', 101)->firstOrFail()->names['en']);
        $nearby = app(PlaceSearchService::class)->nearby(['latitude' => 28.211, 'longitude' => 83.991, 'radius' => 1000, 'category' => 'museums']);
        $this->assertCount(1, $nearby['data']);
        $this->assertEqualsWithDelta(0, $nearby['data'][0]['distance_meters'], 0.1);
        $this->assertSame('Mountain Museum', $nearby['data'][0]['names']['en']);
        $this->assertCount(1, app(PlaceSearchService::class)->search(['q' => 'Mountain'])['data']);
        $indexes = DB::select('SHOW INDEX FROM places');
        $this->assertNotEmpty(array_filter($indexes, fn ($index) => $index->Key_name === 'places_osm_type_osm_id_unique' && (int) $index->Non_unique === 0));
        // Only this generated schema is rolled back. It is retained for inspection.
        $definition = require $migration;
        $definition->down();
        $definition->up();
        $this->assertDatabaseCount('places', 0);
    }
}
