<?php

namespace Tests\Integration;

use App\Models\Attraction;
use App\Models\Destination;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tests\TestCase;

class MySqlNepalCanonicalUpgradeTest extends TestCase
{
    public function test_canonical_and_governance_migrations_upgrade_populated_mysql_database_without_data_loss(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $config = config('database.connections.mysql');
        $this->assertEmpty($config['url']);
        $this->assertContains($config['host'], ['127.0.0.1', 'localhost', '::1']);

        $schema = 'smart_trip_planner_nepal_test_'.bin2hex(random_bytes(6));
        $server = new PDO("mysql:host={$config['host']};port={$config['port']};charset=utf8mb4", $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $server->exec("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $config['database'] = $schema;
        config(['database.connections.nepal_mysql' => $config, 'database.default' => 'nepal_mysql']);
        DB::purge('nepal_mysql');

        try {
            $baseline = array_values(array_filter(
                glob(database_path('migrations/*.php')),
                fn ($path) => basename($path) < '2026_12_03_090000_upgrade_canonical_destinations_and_attractions.php'
            ));
            $this->assertSame(0, Artisan::call('migrate', [
                '--database' => 'nepal_mysql',
                '--path' => $baseline,
                '--realpath' => true,
                '--force' => true,
            ]), Artisan::output());

            $destId = DB::table('destinations')->insertGetId([
                'name' => 'Pokhara',
                'slug' => 'pokhara',
                'destination_type' => 'city',
                'country_code' => 'NP',
                'latitude' => '28.2096000',
                'longitude' => '83.9856000',
                'source_url' => 'https://www.openstreetmap.org/relation/4583123',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $attrId = DB::table('attractions')->insertGetId([
                'destination_id' => $destId,
                'name' => 'International Mountain Museum',
                'slug' => 'international-mountain-museum',
                'place_type' => 'museum',
                'osm_type' => 'way',
                'osm_id' => 12345678,
                'latitude' => '28.1870000',
                'longitude' => '83.9825000',
                'verification_status' => 'verified',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $beforeDest = (array) DB::table('destinations')->find($destId);
            $beforeAttr = (array) DB::table('attractions')->find($attrId);

            // Apply the new canonical + governance migrations
            $this->assertSame(0, Artisan::call('migrate', [
                '--database' => 'nepal_mysql',
                '--force' => true,
            ]), Artisan::output());

            $afterDest = (array) DB::table('destinations')->find($destId);
            $afterAttr = (array) DB::table('attractions')->find($attrId);

            // Existing columns untouched
            $this->assertSame($beforeDest, array_intersect_key($afterDest, $beforeDest));
            $this->assertSame($beforeAttr, array_intersect_key($afterAttr, $beforeAttr));

            // Backfilled canonical metadata present
            $this->assertSame('Pokhara', $afterDest['canonical_name']);
            $this->assertSame('relation', $afterDest['osm_type']);
            $this->assertSame(4583123, (int) $afterDest['osm_id']);
            $this->assertSame('active', $afterDest['status']);

            $this->assertSame('International Mountain Museum', $afterAttr['canonical_name']);
            $this->assertSame('verified', $afterAttr['readiness_status']);

            // All new governance tables exist
            foreach (['place_aliases', 'place_field_provenances', 'place_review_tasks', 'place_media', 'place_duplicate_candidates', 'data_quality_audits'] as $table) {
                $this->assertTrue(Schema::connection('nepal_mysql')->hasTable($table), "Missing governance table {$table}");
            }

            // Models work against MySQL cleanly
            $this->assertSame('Pokhara', Destination::findOrFail($destId)->name);
            $this->assertSame('International Mountain Museum', Attraction::findOrFail($attrId)->name);
        } finally {
            DB::disconnect('nepal_mysql');
            $server->exec("DROP DATABASE IF EXISTS `{$schema}`");
        }
    }
}
