<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\PlanningUpgradeAssertions;
use Tests\TestCase;

class ReviewedPlanningMigrationTest extends TestCase
{
    use PlanningUpgradeAssertions;

    public function test_additive_upgrade_preserves_legacy_records_and_refuses_lossy_schedule_rollback(): void
    {
        $this->assertTrue(app()->environment('testing'));
        config(['database.connections.planning_upgrade_sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true], 'database.default' => 'planning_upgrade_sqlite']);
        DB::purge('planning_upgrade_sqlite');
        $this->assertSame('sqlite', DB::getDriverName());
        $this->assertPlanningUpgrade('planning_upgrade_sqlite');
    }
}
