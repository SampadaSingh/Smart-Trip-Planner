<?php

namespace Tests\Integration;

use App\Models\Attraction;
use App\Models\AttractionCategory;
use App\Models\Destination;
use App\Models\Place;
use App\Models\User;
use App\Services\Geographic\OsmImportService;
use App\Services\Geographic\PlaceSearchService;
use App\Services\Geographic\SourcePlacePromotionService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class MySqlSourcePlacePromotionTest extends TestCase
{
    public function test_promotion_and_bounded_source_queries_in_an_isolated_mysql_schema(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $config = config('database.connections.mysql');
        $this->assertEmpty($config['url']);
        $this->assertContains($config['host'], ['localhost', '127.0.0.1', '::1']);
        $schema = 'smart_trip_planner_review_test_'.bin2hex(random_bytes(6));
        $this->assertMatchesRegularExpression('/\Asmart_trip_planner_review_test_[a-f0-9]{12}\z/', $schema);
        $this->assertNotSame($config['database'], $schema);
        $server = new PDO("mysql:host={$config['host']};port={$config['port']};charset=utf8mb4", $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $server->exec("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $config['database'] = $schema;
        config(['database.connections.review_fixture_mysql' => $config, 'database.default' => 'review_fixture_mysql']);
        DB::purge('review_fixture_mysql');
        $this->assertSame($schema, DB::scalar('SELECT DATABASE()'));
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'review_fixture_mysql', '--force' => true]), Artisan::output());
        app(OsmImportService::class)->import(base_path('tests/Fixtures/osm-places.geojsonseq'));
        $source = Place::where('osm_id', 101)->firstOrFail();
        $destination = Destination::create(['name' => 'Pokhara', 'slug' => 'pokhara', 'destination_type' => 'city', 'is_active' => true]);
        $category = AttractionCategory::create(['name' => 'Museums', 'slug' => 'museums', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin']);
        $assignment = ['name' => 'Mountain Museum', 'destination_id' => $destination->id, 'category_id' => $category->id];
        $promotion = app(SourcePlacePromotionService::class);
        $attraction = $promotion->promote($source, $assignment, $admin);
        $attraction->update(['name' => 'Curated name', 'description' => 'Protected description', 'entrance_fee' => 50, 'latitude' => 28.212]);
        $before = $attraction->fresh()->getAttributes();
        $repeated = $promotion->promote($source, $assignment, $admin);
        $this->assertSame($before, $repeated->getAttributes());
        $this->assertDatabaseCount('attractions', 1);
        $this->assertDatabaseCount('admin_activity_logs', 1);
        $this->assertSame($source->names, $repeated->osm_snapshot['names']);
        $this->assertSame($source->osm_tags, $repeated->osm_tags);
        $search = app(PlaceSearchService::class);
        $this->assertCount(1, $search->markers(['south' => 28, 'north' => 29, 'west' => 83, 'east' => 85, 'category' => 'museums'])['data']);
        $nearby = $search->nearby(['latitude' => $source->latitude, 'longitude' => $source->longitude, 'radius' => 1000, 'category' => 'museums', 'per_page' => 1]);
        $this->assertCount(1, $nearby['data']);
        $this->assertEqualsWithDelta(0, $nearby['data'][0]['distance_meters'], 0.1);
        $this->assertSame('source_place:'.$source->id, $nearby['data'][0]['selection_key']);
        // Same numeric OSM ID with another element type is a separate feature.
        $other = $source->replicate();
        $other->osm_type = 'way';
        $other->save();
        $promotion->promote($other, $assignment, $admin);
        $this->assertDatabaseCount('attractions', 2);
        $this->assertSame('Curated name', Attraction::findOrFail($attraction->id)->name);
        fwrite(STDOUT, "\nIsolated MySQL review fixture retained: {$schema}\n");
    }
}
