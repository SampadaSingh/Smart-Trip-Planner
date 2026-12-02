<?php

namespace Tests\Integration;

use App\Services\Planning\OpeningHoursService;
use App\Services\Planning\PlanningReadinessService;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\Support\PlanningCatalogFixture;
use Tests\Support\PlanningUpgradeAssertions;
use Tests\TestCase;

class MySqlReviewedPlanningCatalogTest extends TestCase
{
    use PlanningUpgradeAssertions;

    public function test_native_mysql_upgrade_preserves_records_and_supports_reviewed_planning_fixture(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $config = config('database.connections.mysql');
        $this->assertEmpty($config['url']);
        $this->assertContains($config['host'], ['localhost', '127.0.0.1', '::1']);
        $schema = 'smart_trip_planner_planning_test_'.bin2hex(random_bytes(6));
        $this->assertMatchesRegularExpression('/^smart_trip_planner_planning_test_[a-f0-9]{12}$/D', $schema);
        $this->assertNotSame($config['database'], $schema);
        $server = new PDO("mysql:host={$config['host']};port={$config['port']};charset=utf8mb4", $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $server->exec("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $config['database'] = $schema;
        config(['database.connections.planning_fixture_mysql' => $config, 'database.default' => 'planning_fixture_mysql']);
        DB::purge('planning_fixture_mysql');
        $this->assertSame($schema, DB::scalar('SELECT DATABASE()'));
        $this->assertPlanningUpgrade('planning_fixture_mysql');
        $data = PlanningCatalogFixture::dataset();
        foreach ($data['places'] as $place) {
            $this->assertTrue(app(PlanningReadinessService::class)->check($place)['ready']);
            $this->assertSame('open', app(OpeningHoursService::class)->forDate($place, '2026-12-07')['status']);
        }
        fwrite(STDOUT, "\nIsolated planning MySQL fixture retained: {$schema}\n");
    }
}
